<?php

namespace App\Services;

use App\Models\ExactConnection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Koppeling met Exact Online (alleen lezen): leveranciers, inkoopfacturen en betalingen.
 * OAuth 2: een beheerder koppelt één keer; Atlas ververst het token zelf.
 */
class ExactOnline
{
    /** Client ID en secret: eerst wat een beheerder in Atlas invulde, anders uit .env. */
    public static function clientId(): ?string
    {
        return \App\Support\Settings::get('exact_client_id') ?: config('services.exact.client_id');
    }

    private static function clientSecret(): ?string
    {
        return \App\Support\Settings::get('exact_client_secret') ?: config('services.exact.client_secret');
    }

    public static ?string $lastWarning = null;

    public static function configured(): bool
    {
        return filled(self::clientId()) && filled(self::clientSecret());
    }

    public static function connection(): ?ExactConnection
    {
        return ExactConnection::whereNotNull('refresh_token')->latest('id')->first();
    }

    public static function connected(): bool
    {
        return self::configured() && self::connection()?->division !== null;
    }

    public static function redirectUri(): string
    {
        return route('exact.callback');
    }

    private static function base(): string
    {
        return rtrim(config('services.exact.base_url'), '/');
    }

    public static function authUrl(string $state): string
    {
        return self::base().'/api/oauth2/auth?'.http_build_query([
            'client_id' => self::clientId(),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'state' => $state,
            'force_login' => 0,
        ]);
    }

    /** Code uit de callback omzetten in tokens en de huidige administratie ophalen. */
    public static function connect(string $code, ?int $userId): ExactConnection
    {
        $t = self::tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::redirectUri()]);
        ExactConnection::query()->delete();
        $c = ExactConnection::create([
            'access_token' => $t['access_token'], 'refresh_token' => $t['refresh_token'],
            'expires_at' => now()->addSeconds((int) ($t['expires_in'] ?? 600) - 30), 'connected_by' => $userId,
        ]);
        $me = Http::withToken($t['access_token'])->acceptJson()->timeout(20)
            ->get(self::base().'/api/v1/current/Me', ['$select' => 'CurrentDivision,DivisionCustomerName'])->throw()->json('d.results.0');
        $c->forceFill(['division' => $me['CurrentDivision'] ?? null, 'division_name' => $me['DivisionCustomerName'] ?? null])->save();

        return $c;
    }

    private static function tokenRequest(array $params): array
    {
        $r = Http::asForm()->acceptJson()->timeout(20)->post(self::base().'/api/oauth2/token', $params + [
            'client_id' => self::clientId(),
            'client_secret' => self::clientSecret(),
        ]);
        if (! $r->successful() || ! $r->json('access_token')) {
            throw new RuntimeException('Exact Online weigerde de aanmelding ('.$r->status().'). Koppel opnieuw via Instellingen > Exact Online.');
        }

        return $r->json();
    }

    /** Geldig toegangstoken; ververst indien nodig. Exact vervangt het refresh-token telkens, dus dit gebeurt onder slot. */
    private static function token(): array
    {
        return DB::transaction(function () {
            $c = ExactConnection::whereNotNull('refresh_token')->latest('id')->lockForUpdate()->first();
            if (! $c || ! $c->division) {
                throw new RuntimeException('Exact Online is nog niet gekoppeld.');
            }
            if (! $c->expires_at || $c->expires_at->isPast()) {
                $t = self::tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $c->refresh_token]);
                $c->forceFill([
                    'access_token' => $t['access_token'], 'refresh_token' => $t['refresh_token'] ?? $c->refresh_token,
                    'expires_at' => now()->addSeconds((int) ($t['expires_in'] ?? 600) - 30),
                ])->save();
            }

            return [$c->access_token, $c->division];
        });
    }

    /** GET op de REST-API, met paginering; geeft de rijen terug. */
    public static function get(string $path, array $query = [], int $maxPages = 5): array
    {
        [$token, $division] = self::token();
        $url = self::base().'/api/v1/'.$division.'/'.ltrim($path, '/');
        $rows = [];
        for ($page = 0; $url && $page < $maxPages; $page++) {
            // Exact laat $select weg in de link naar de volgende pagina, maar eist hem wel.
            // Een query-array zou de bestaande query (met $skiptoken) vervangen, dus aan de URL plakken.
            if ($page > 0 && isset($query['$select']) && ! str_contains(urldecode($url), '$select')) {
                $url .= (str_contains($url, '?') ? '&' : '?').'$select='.rawurlencode($query['$select']);
            }
            $r = Http::withToken($token)->acceptJson()->timeout(30)->get($url, $page === 0 ? $query : null);
            if (! $r->successful()) {
                $msg = $r->json('error.message.value') ?? $r->json('error.message') ?? mb_substr(strip_tags($r->body()), 0, 200);
                throw new RuntimeException('Exact Online gaf een fout ('.$r->status().') bij '.$path.': '.(is_string($msg) ? $msg : json_encode($msg)));
            }
            $rows = array_merge($rows, $r->json('d.results') ?? $r->json('d') ?? []);
            $url = $r->json('d.__next');
        }

        return $rows;
    }

    /** Lijnen van inkoopfacturen (omschrijving en bedrag zonder btw), per factuur. */
    public static function purchaseLines(array $entryIds): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($entryIds)), 10) as $chunk) {
            $filter = implode(' or ', array_map(fn ($id) => "EntryID eq guid'".$id."'", $chunk));
            foreach (self::get('purchaseentry/PurchaseEntryLines', [
                '$filter' => $filter,
                '$select' => 'ID,EntryID,LineNumber,Description,AmountDC,VATAmountDC',
            ]) as $l) {
                $out[$l['EntryID']][] = [
                    'id' => $l['ID'], 'line' => (int) ($l['LineNumber'] ?? 0),
                    'description' => trim((string) ($l['Description'] ?? '')),
                    'amount' => round(abs((float) ($l['AmountDC'] ?? 0)), 2),
                ];
            }
        }
        foreach ($out as &$lines) {
            usort($lines, fn ($a, $b) => $a['line'] <=> $b['line']);
        }

        return $out;
    }

    public static function date(?string $v): ?Carbon
    {
        if (! $v) {
            return null;
        }
        if (preg_match('/Date\((-?\d+)/', $v, $m)) {
            return Carbon::createFromTimestampMs((int) $m[1])->startOfDay();
        }

        return Carbon::parse($v)->startOfDay();
    }

    /** Betaaldatum uit een betaling van Exact: EndDate, anders de laatste wijziging van een afgeletterde betaling. */
    private static function paidOn(?array $p): ?Carbon
    {
        if (! $p || ! in_array((int) ($p['Status'] ?? 20), [40, 50], true)) {
            return null;
        }

        return self::date($p['EndDate'] ?? null) ?? self::date($p['Modified'] ?? null);
    }

    private static function q(string $s): string
    {
        return str_replace("'", "''", $s);
    }

    /** Leveranciers waarvan de naam het zoekwoord bevat. */
    public static function suppliers(string $name): array
    {
        return self::get('crm/Accounts', [
            '$filter' => "IsSupplier eq true and substringof('".self::q(mb_strtolower($name))."',tolower(Name)) eq true",
            '$select' => 'ID,Code,Name',
        ], 2);
    }

    /**
     * Inkoopfacturen van die leveranciers sinds een datum, met de stand: nog open of betaald, en de betaaldatum.
     * Elk resultaat: id, number (ons boekingsnummer), their_ref (hun factuurnummer), date, amount, description, supplier, open, paid_on.
     */
    public static function purchaseInvoices(array $supplierIds, Carbon $since): array
    {
        $out = [];
        foreach ($supplierIds as $id) {
            $entries = self::get('purchaseentry/PurchaseEntries', [
                '$filter' => "Supplier eq guid'".$id."' and EntryDate ge datetime'".$since->format('Y-m-d')."'",
                '$select' => 'EntryID,EntryNumber,YourRef,EntryDate,AmountDC,VATAmountDC,Description,SupplierName',
                '$orderby' => 'EntryDate desc',
            ]);
            // Betalingen (cashflow): status 20 open, 30 geselecteerd, 40 betaald, 50 afgeletterd.
            // EndDate = de datum waarop de factuur niet meer openstaat, dus de betaaldatum.
            try {
                $payments = self::get('cashflow/Payments', [
                    '$filter' => "Account eq guid'".$id."'",
                    '$select' => 'EntryNumber,Status,EndDate,EndPeriod,EndYear,Modified',
                ]);
            } catch (RuntimeException $e) {
                // Terugval: alleen open of niet open, zonder betaaldatum
                report($e);
                self::$lastWarning = $e->getMessage();
                $open = self::get('read/financial/PayablesList', ['$filter' => "AccountId eq guid'".$id."'", '$select' => 'InvoiceNumber']);
                $openNr = array_map('strval', array_column($open, 'InvoiceNumber'));
                $payments = array_map(fn ($e) => ['EntryNumber' => $e['EntryNumber'] ?? null, 'Status' => in_array((string) ($e['EntryNumber'] ?? ''), $openNr, true) ? 20 : 40, 'EndDate' => null], $entries);
            }
            $byEntry = [];
            foreach ($payments as $p) {
                $byEntry[(string) ($p['EntryNumber'] ?? '')] = $p;
            }
            foreach ($entries as $e) {
                $ref = trim((string) ($e['YourRef'] ?? ''));
                $out[] = [
                    'id' => $e['EntryID'], 'number' => (string) ($e['EntryNumber'] ?? ''), 'their_ref' => $ref,
                    'date' => self::date($e['EntryDate'] ?? null),
                    // bedrag zonder btw (bij btw verlegd is de btw 0)
                    // Exact boekt inkoop negatief; Atlas toont het bedrag positief
                    'amount' => round(abs((float) ($e['AmountDC'] ?? 0)) - abs((float) ($e['VATAmountDC'] ?? 0)), 2), 'amount_incl' => abs((float) ($e['AmountDC'] ?? 0)),
                    'description' => $e['Description'] ?? '', 'supplier' => $e['SupplierName'] ?? '',
                    'open' => ! in_array((int) ($byEntry[(string) ($e['EntryNumber'] ?? '')]['Status'] ?? 20), [40, 50], true),
                    'paid_on' => self::paidOn($byEntry[(string) ($e['EntryNumber'] ?? '')] ?? null),
                ];
            }
        }
        usort($out, fn ($a, $b) => ($b['date']?->timestamp ?? 0) <=> ($a['date']?->timestamp ?? 0));

        return $out;
    }
}
