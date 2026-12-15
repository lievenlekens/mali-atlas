<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Plan;
use App\Models\User;
use App\Services\BudgetCalculator;
use App\Support\Access;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Controleert de rechten en de berekening op de echte database, binnen een transactie die altijd teruggedraaid wordt.
 * Draai na elke deploy: php artisan atlas:selftest
 */
class SelfTest extends Command
{
    protected $signature = 'atlas:selftest {--stil : Alleen fouten tonen, op de foutuitvoer (voor de dagelijkse controle)}';

    protected $description = 'Test rechten per rol en budgetberekening (verandert niets in de database)';

    private int $fails = 0;

    private array $failed = [];

    public function handle(): int
    {
        DB::beginTransaction();
        try {
            $this->run_();
        } finally {
            DB::rollBack();
            Auth::logout();
        }
        if ($this->option('stil')) {
            if ($this->fails) {
                fwrite(STDERR, "Atlas: {$this->fails} controle(s) mislukt.\n".implode("\n", $this->failed)."\n");
            }

            return $this->fails ? self::FAILURE : self::SUCCESS;
        }
        $this->line('');
        $this->fails ? $this->error("{$this->fails} controle(s) mislukt.") : $this->info('Alle controles geslaagd.');

        return $this->fails ? self::FAILURE : self::SUCCESS;
    }

    private function check(string $label, bool $ok): void
    {
        if (! $this->option('stil')) {
            $this->line(($ok ? '<info>OK  </info> ' : '<error>FOUT</error> ').$label);
        }
        if (! $ok) {
            $this->fails++;
            $this->failed[] = 'FOUT '.$label;
        }
    }

    private function run_(): void
    {
        $mk = fn ($role, $n) => User::create(['name' => $n, 'email' => "selftest-$n@example.invalid", 'password' => 'x'.str_repeat('y', 20), 'role' => $role]);
        $admin = $mk('beheerder', 'admin');
        $am = $mk('accountmanager', 'am');
        $amOther = $mk('accountmanager', 'am2');
        $exec = $mk('uitvoerder', 'exec');
        $boss = $mk('extern', 'beslisser');
        $staff = $mk('extern', 'medewerker');
        $partner = $mk('extern', 'partner');
        $stranger = $mk('extern', 'vreemde');
        $expired = $mk('extern', 'verlopen');

        $client = Client::create(['name' => 'Selftest klant', 'language' => 'nl']);
        $other = Client::create(['name' => 'Andere klant', 'language' => 'nl']);
        $client->users()->attach([
            $am->id => ['access_role' => 'team'], $exec->id => ['access_role' => 'team'],
            $boss->id => ['access_role' => 'klant_beslisser'], $staff->id => ['access_role' => 'klant_medewerker'],
            $partner->id => ['access_role' => 'partner'],
        ]);
        $client->users()->attach($expired->id, ['access_role' => 'klant_beslisser', 'expires_on' => now()->subDay()->toDateString()]);
        $other->users()->attach($stranger->id, ['access_role' => 'klant_beslisser']);
        $other->users()->attach($amOther->id, ['access_role' => 'team']);

        $plan = $client->plans()->create(['name' => 'Test', 'year' => 2027, 'total_budget' => 144000, 'season' => Plan::DEFAULT_SEASON, 'commission_partner' => 'Glenaki', 'commission_pct' => 10, 'invoice_mode' => 'gelijk']);
        $be = $plan->markets()->create(['name' => 'België', 'share_pct' => 85]);
        $lu = $plan->markets()->create(['name' => 'Luxemburg', 'share_pct' => 15]);
        $g = $be->placements()->create(['channel' => 'Google Ads', 'share_pct' => 28, 'cpm' => 2.5, 'cpc' => 0.19, 'management_fee' => 150]);
        $be->placements()->create(['channel' => 'Facebook', 'share_pct' => 72, 'cpm' => 2.7, 'management_fee' => 150, 'visible_to_partners' => true]);
        $lu->placements()->create(['channel' => 'Google Ads', 'share_pct' => 100, 'cpm' => 2.5]);

        // Berekening
        $calc = BudgetCalculator::for($plan->fresh());
        $rows = $calc->rows();
        $google = $rows[0];
        $this->check('Google België jaarbudget = 144.000 × 85% × 28% = 34.272', abs($google['yearly'] - 34272) < 0.01);
        $this->check('Google België januari = 34.272 × 5% = 1.713,60', abs($google['months'][0] - 1713.6) < 0.01);
        $this->check('Mediakost = jaarbudget − 12 × 150', abs($google['media_total'] - (34272 - 1800)) < 0.05);
        $this->check('Verwachte views = mediakost / CPM × 1000', $google['impressions'] === (int) round((34272 - 1800) / 2.5 * 1000));
        $this->check('Maandtotalen samen = totaalbudget', abs(array_sum($calc->monthTotals()) - 144000) < 0.5);
        $this->check('Geen waarschuwingen bij een correct plan', $calc->warnings() === []);
        $g->update(['share_pct' => 30]);
        $this->check('Waarschuwing als kanalen niet op 100% uitkomen', count(BudgetCalculator::for($plan->fresh())->warnings()) === 1);
        $g->update(['share_pct' => 28]);

        // Kanaal dat maar een deel van het jaar loopt
        $tt = $be->placements()->create(['channel' => 'TikTok zomer', 'share_pct' => 0, 'management_fee' => 100, 'active_months' => [4, 5, 6, 7, 8]]);
        $tt->update(['share_pct' => 10]);
        $row = collect(BudgetCalculator::for($plan->fresh())->rows())->first(fn ($r) => $r['placement']->id === $tt->id);
        $this->check('Kanaal april tot augustus: niets in januari en december', $row['months'][0] == 0 && $row['months'][11] == 0);
        $this->check('Kanaal april tot augustus: jaarbudget volledig verdeeld over die maanden', abs(array_sum($row['months']) - $row['yearly']) < 0.05);
        $this->check('Management fee alleen in de actieve maanden', abs($row['fee_total'] - 500) < 0.01);
        $tt->delete();

        // Kanaal met een eigen seizoensverdeling
        $g->update(['season' => [20, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 80]]);
        $row = collect(BudgetCalculator::for($plan->fresh())->rows())->first(fn ($r) => $r['placement']->id === $g->id);
        $this->check('Eigen seizoen: januari 20% en december 80% van het kanaalbudget', abs($row['months'][0] - $row['yearly'] * 0.2) < 0.05 && $row['months'][5] == 0 && abs(array_sum($row['months']) - $row['yearly']) < 0.05);
        $g->update(['season' => null]);

        // Campagne over de jaargrens: december tot februari
        $camp = new Plan(['name' => 'Selftest campagne', 'year' => 2026, 'start_month' => 12, 'month_count' => 3, 'total_budget' => 3000]);
        $this->check('Campagne dec-feb: drie maanden, tweede maand is januari van het volgende jaar', $camp->monthNames() === ['dec', 'jan', 'feb'] && $camp->calendar(2) === [2027, 1] && $camp->indexOf(2027, 2) === 3 && $camp->indexOf(2026, 11) === null);
        $this->check('Campagne dec-feb: periode als tekst', $camp->period() === 'dec 2026 – feb 2027' && ! $camp->isCalendarYear());
        $this->check('Campagne dec-feb: standaardseizoen telt op tot 100', abs(array_sum($camp->defaultSeason()) - 100) < 0.05 && count($camp->defaultSeason()) === 3);

        // Rechten: niet gedeeld
        $plan->refresh();
        $this->check('Beheerder ziet plan', Access::canSeePlan($admin, $plan));
        $this->check('Accountmanager van de klant ziet en beheert plan', Access::canSeePlan($am, $plan) && Access::canManagePlan($am, $plan));
        $this->check('Accountmanager van een andere klant ziet niets', ! Access::canSeePlan($amOther, $plan) && ! Access::canManagePlan($amOther, $plan));
        $this->check('Uitvoerder ziet plan maar beheert niet en ziet geen interne financiën', Access::canSeePlan($exec, $plan) && ! Access::canManagePlan($exec, $plan) && ! Access::canSeeInternalFinance($exec, $plan));
        $this->check('Klant ziet een niet-gedeeld plan niet', ! Access::canSeePlan($boss, $plan) && ! Access::canSeeAmounts($boss, $plan));

        // Gedeeld
        $plan->forceFill(['shared_at' => now(), 'share_budget' => true])->save();
        $plan->refresh();
        $this->check('Beslisser ziet gedeeld plan met bedragen', Access::canSeePlan($boss, $plan) && Access::canSeeAmounts($boss, $plan));
        $this->check('Medewerker ziet plan zonder bedragen', Access::canSeePlan($staff, $plan) && ! Access::canSeeAmounts($staff, $plan));
        $this->check('Partner ziet plan zonder bedragen', Access::canSeePlan($partner, $plan) && ! Access::canSeeAmounts($partner, $plan));
        $this->check('Klant van een andere klant ziet niets', ! Access::canSeePlan($stranger, $plan));
        $this->check('Verlopen toegang ziet niets', ! Access::canSeePlan($expired, $plan));
        $this->check('Geen enkele externe ziet interne financiën', collect([$boss, $staff, $partner])->every(fn ($u) => ! Access::canSeeInternalFinance($u, $plan)));
        $plan->forceFill(['share_budget' => false])->save();
        $this->check('Bedragen uit: ook beslisser ziet geen bedragen', ! Access::canSeeAmounts($boss, $plan->refresh()));
        $plan->forceFill(['share_budget' => true])->save();

        // Maandrapporten: lezen, voorstel, en kosten blijven intern
        $tmp = tempnam(sys_get_temp_dir(), 'atl');
        file_put_contents($tmp, "Campaign name,Reach,Impressions,Link clicks,Amount spent (EUR)\nMalta BE - Facebook,1000,43.210,99,4321.99\nTotal,1000,43.210,99,4321.99\n");
        $camps = \App\Services\ReportReader::campaigns(\App\Services\ReportReader::table($tmp, 'csv'));
        @unlink($tmp);
        $this->check('Rapport lezen: campagne, impressies, klikken en kosten; totaalregel overgeslagen', count($camps) === 1 && $camps[0]['impressions'] === 43210 && $camps[0]['clicks'] === 99 && $camps[0]['spend'] == 4321.99);
        $planRows = BudgetCalculator::for($plan->fresh('markets.placements'))->rows();
        $fb = collect($planRows)->first(fn ($r) => $r['placement']->channel === 'Facebook')['placement'];
        $sg = (new \App\Services\ResultMatcher($planRows))->suggest('Malta BE - Facebook');
        $this->check('Rapport: campagne "Malta BE - Facebook" naar kanaal Facebook België', $sg['placement_id'] === $fb->id);
        \App\Models\Result::create(['plan_id' => $plan->id, 'placement_id' => $fb->id, 'month' => 3, 'impressions' => 43210, 'clicks' => 99, 'spend' => 4321.99]);

        // Opvolging: geboekt en gefactureerd blijven intern, besteed alleen voor wie bedragen ziet
        $g->forceFill(['booked_amount' => 77777, 'invoiced_amount' => 66666, 'realised_amount' => 55555])->save();
        $plan->load('markets.placements');
        $t = BudgetCalculator::for($plan)->tracking();
        $this->check('Opvolging telt geboekt, gefactureerd en gerealiseerd op', abs($t['booked'] - 77777) < 0.01 && abs($t['realised'] - 55555) < 0.01 && $t['has_realised']);

        // Wat er echt op het scherm komt
        $plan->tasks()->create(['title' => 'Interne taak geheim', 'visibility' => 'intern']);
        $plan->tasks()->create(['title' => 'Taak voor klant', 'visibility' => 'klant']);
        $plan->tasks()->create(['title' => 'Taak voor partner', 'visibility' => 'partner']);
        $plan->decisions()->create(['title' => 'Interne beslissing geheim', 'decided_on' => now(), 'visibility' => 'intern']);
        $plan->decisions()->create(['title' => 'Gedeelde beslissing', 'decided_on' => now(), 'visibility' => 'klant']);

        $html = fn (User $u) => $this->render($u, $plan);
        foreach (['beslisser' => $boss, 'medewerker' => $staff, 'partner' => $partner] as $label => $u) {
            $h = $html($u);
            // Sinds 14-12-2026 (beslissing Lieven) ziet wie bedragen mag zien ook de opdeling mediakost en management fee. Wie geen bedragen ziet, ziet ze nooit.
            $this->check("Scherm $label: geen commissie of partner als die niet gedeeld is", $h !== null && ! str_contains($h, 'Glenaki'));
            if ($label !== 'beslisser') {
                $this->check("Scherm $label: geen management fee of mediakost", ! str_contains($h ?? '', 'Management fee') && ! str_contains($h ?? '', 'Mediakost'));
            }
            $this->check("Scherm $label: geen interne taak of beslissing", $h !== null && ! str_contains($h, 'Interne taak geheim') && ! str_contains($h, 'Interne beslissing geheim'));
        }
        $this->check('Scherm beslisser toont besteed, maar niet geboekt of gefactureerd', str_contains($html($boss) ?? '', '55.555') && ! str_contains($html($boss) ?? '', '77.777') && ! str_contains($html($boss) ?? '', '66.666'));
        $this->check('Scherm medewerker en partner tonen geen opvolgingsbedragen', collect([$staff, $partner])->every(fn ($u) => ! preg_match('/55\.555|77\.777|66\.666/', $html($u) ?? '')));
        $this->check('Klantweergave toont resultaten maar nooit de kosten uit het rapport', str_contains($html($boss) ?? '', '43.210') && ! str_contains($html($boss) ?? '', '4.321,99') && ! str_contains($html($staff) ?? '', '4.321,99'));
        $this->check('Scherm toont de kalender', str_contains($html($staff) ?? '', 'v-cal'));

        // Commissie: alleen op mediakost, alleen zichtbaar als wij ze delen
        $calcC = BudgetCalculator::for($plan->fresh('markets.placements'));
        $this->check('Commissie per maand telt op tot % van de mediakost (niet van de fee)', abs(array_sum($calcC->commissionByMonth()) - $calcC->internal()['commission']) < 0.1);
        $plan->forceFill(['commission_pct' => 10, 'commission_partner' => 'Glenaki', 'share_commission' => false])->save();
        $this->check('Commissie niet gedeeld: beslisser ziet ze niet', ! str_contains($html($boss) ?? '', 'id="commission"'));
        $plan->forceFill(['share_commission' => true])->save();
        $this->check('Btw-zin in de taal van de klant bij de bedragen', str_contains($html($boss) ?? '', 'vat-note'));
        \App\Models\CommissionSettlement::create(['plan_id' => $plan->id, 'month' => 1, 'partner_invoice_number' => 'GL-2026-001', 'paid_on' => now()]);
        $this->check('Commissie gedeeld: beslisser ziet bedrag en factuurnummer', str_contains($html($boss) ?? '', 'id="commission"') && str_contains($html($boss) ?? '', 'GL-2026-001'));
        $this->check('Commissie gedeeld: medewerker en partner zien ze niet', collect([$staff, $partner])->every(fn ($u) => ! str_contains($html($u) ?? '', 'id="commission"')));
        $plan->forceFill(['share_commission' => false])->save();

        // Exact Online: inkoopfacturen lezen en open/betaald herkennen (met nagebootste antwoorden)
        config(['services.exact.client_id' => 'test', 'services.exact.client_secret' => 'test', 'services.exact.base_url' => 'https://exact.test']);
        \App\Models\ExactConnection::create(['access_token' => 'a', 'refresh_token' => 'r', 'expires_at' => now()->addHour(), 'division' => 123]);
        \Illuminate\Support\Facades\Http::fake([
            'exact.test/api/v1/123/purchaseentry/PurchaseEntryLines*' => \Illuminate\Support\Facades\Http::response(['d' => ['results' => [
                ['ID' => 'l2', 'EntryID' => 'e1', 'LineNumber' => 2, 'Description' => 'Commissie Seabourn oktober', 'AmountDC' => -400, 'VATAmountDC' => 0],
                ['ID' => 'l1', 'EntryID' => 'e1', 'LineNumber' => 1, 'Description' => 'Commissie Malta oktober 2026', 'AmountDC' => -1110, 'VATAmountDC' => 0],
            ]]]),
            'exact.test/api/v1/123/purchaseentry/*' => \Illuminate\Support\Facades\Http::response(['d' => ['results' => [
                ['EntryID' => 'e1', 'EntryNumber' => 26001, 'YourRef' => 'GL-1', 'EntryDate' => '/Date(1767225600000)/', 'AmountDC' => 1110, 'Description' => 'Commissie jan', 'SupplierName' => 'Glenaki'],
                ['EntryID' => 'e2', 'EntryNumber' => 26002, 'YourRef' => 'GL-2', 'EntryDate' => '/Date(1769904000000)/', 'AmountDC' => 1110, 'Description' => 'Commissie feb', 'SupplierName' => 'Glenaki'],
            ]]]),
            'exact.test/api/v1/123/cashflow/Payments*' => \Illuminate\Support\Facades\Http::response(['d' => ['results' => [
                ['EntryNumber' => 26001, 'Status' => 50, 'EndDate' => '/Date(1770681600000)/'],
                ['EntryNumber' => 26002, 'Status' => 20, 'EndDate' => null],
            ]]]),
        ]);
        $inv = collect(\App\Services\ExactOnline::purchaseInvoices(['00000000-0000-0000-0000-000000000001'], now()->subYear()))->keyBy('their_ref');
        $this->check('Exact: factuur die niet meer openstaat = betaald, openstaande = open', $inv->count() === 2 && $inv['GL-1']['open'] === false && $inv['GL-2']['open'] === true && $inv['GL-1']['date']?->format('Y-m-d') === '2026-01-01');
        $lines = \App\Services\ExactOnline::purchaseLines(['e1']);
        $this->check('Exact: factuurlijnen in volgorde, bedragen positief', count($lines['e1'] ?? []) === 2 && $lines['e1'][0]['id'] === 'l1' && $lines['e1'][1]['amount'] == 400);
        $sea = (new Plan)->forceFill(['client_id' => $plan->client_id, 'name' => 'Seabourn', 'year' => 2026, 'total_budget' => 0, 'season' => Plan::DEFAULT_SEASON, 'commission_partner' => 'Glenaki', 'commission_pct' => 10]);
        $sea->save();
        $mt = (new Plan)->forceFill(['client_id' => $plan->client_id, 'name' => 'Malta Benelux', 'year' => 2026, 'total_budget' => 0, 'season' => Plan::DEFAULT_SEASON, 'commission_partner' => 'Glenaki', 'commission_pct' => 10]);
        $mt->save();
        $m = new \App\Services\CommissionMatcher(Plan::with('client')->whereIn('id', [$sea->id, $mt->id, $plan->id])->get());
        $a = $m->suggest('Commissie Malta oktober 2026', \Illuminate\Support\Carbon::create(2026, 11, 2));
        $b = $m->suggest('Commissie Seabourn oktober', \Illuminate\Support\Carbon::create(2026, 11, 2));
        $this->check('Koppelen op omschrijving: Malta-lijn naar Malta, oktober', $a['plan']?->id === $mt->id && $a['month'] === 10 && $a['sure']);
        $this->check('Koppelen op omschrijving: Seabourn-lijn op dezelfde factuur naar Seabourn', $b['plan']?->id === $sea->id && $b['month'] === 10);
        $c = $m->suggest('commissie Seabourn Q4', \Illuminate\Support\Carbon::create(2026, 11, 28), false);
        $this->check('Kwartaal in omschrijving: Q4 = oktober tot december', $c['month'] === 'q4' && \App\Services\CommissionMatcher::monthsOf('q4') === [10, 11, 12]);
        $d = (new \App\Services\CommissionMatcher(Plan::with('client')->whereIn('id', [$mt->id])->get()))->suggest('commissie Seabourn Q4', \Illuminate\Support\Carbon::create(2026, 11, 28), false);
        $this->check('Lijn over een ander project op een factuur met meer lijnen: geen verkeerd voorstel', $d['plan'] === null);
        $this->check('Exact: betaaldatum komt uit Exact (10-02-2026), openstaande heeft er geen', $inv['GL-1']['paid_on']?->format('Y-m-d') === '2026-02-10' && $inv['GL-2']['paid_on'] === null);
        $this->check('Scherm beslisser toont bedragen', str_contains($html($boss) ?? '', '34.272'));
        // Het interne plan (met commissie, opvolging, markten) moet voor een beheerder zonder fout tonen
        $plan->forceFill(['commission_pct' => 10, 'commission_partner' => 'Testpartner'])->save();
        Auth::login($admin);
        try {
            $ck = app(\App\Http\Controllers\CockpitController::class)->index(tap(\Illuminate\Http\Request::create('/cockpit'), fn ($r) => $r->setUserResolver(fn () => $admin)))->render();
        } catch (\Throwable $e) {
            $ck = null;
            $this->line('   '.$e->getMessage());
        } finally {
            Auth::logout();
        }
        $this->check('Cockpit toont zonder fout', $ck !== null && str_contains($ck, 'Open taken'));
        Auth::login($boss);
        try {
            $mine = app(\App\Http\Controllers\PortalController::class)->index(tap(\Illuminate\Http\Request::create('/mijn'), fn ($r) => $r->setUserResolver(fn () => $boss)))->render();
        } catch (\Throwable $e) {
            $mine = null;
            $this->line('   '.$e->getMessage());
        } finally {
            Auth::logout();
        }
        $this->check('Mijn plannen toont zonder fout voor de klant', $mine !== null && str_contains($mine, 'pi-plan'));
        $this->check('Intern plan toont zonder fout, met commissie en markten', str_contains($this->renderInternal($admin, $plan) ?? '', 'Zo rekenen we'));
        $this->check('Scherm beslisser toont de opdeling mediakost en management fee', str_contains($html($boss) ?? '', 'Mediakost') && str_contains($html($boss) ?? '', 'Management fee'));
        $this->check('Scherm medewerker toont geen bedragen', ! str_contains($html($staff) ?? '', '34.272') && ! str_contains($html($staff) ?? '', '144.000'));
        $this->check('Scherm partner toont alleen zichtbare kanalen', str_contains($html($partner) ?? '', 'Facebook') && ! str_contains($html($partner) ?? '', 'Google Ads'));
        $this->check('Scherm partner toont geen klant-beslissingen', ! str_contains($html($partner) ?? '', 'Gedeelde beslissing'));
        $this->check('Scherm vreemde klant: geweigerd', $html($stranger) === null);
        $client->update(['language' => 'fr']);
        $fr = $html($boss) ?? '';
        $this->check('Franstalige klant ziet het plan in het Frans', str_contains($fr, 'Budget par mois') && str_contains($fr, 'Marché'));
        $client->update(['language' => 'en']);
        $en = $html($staff) ?? '';
        $this->check('Engelstalige klant ziet het plan in het Engels, zonder interne kolommen', str_contains($en, 'Calendar') && ! str_contains($en, 'Media cost') && ! str_contains($en, 'Management fee'));
        $client->update(['language' => 'nl']);
        app()->setLocale('nl');
        $plan->forceFill(['shared_at' => null])->save();
        $this->check('Na stoppen met delen: beslisser geweigerd', $html($boss) === null);

        // Uitnodigingen en wachtwoord vergeten
        $boss->forceFill(['language' => 'fr'])->save();
        $token = \Illuminate\Support\Facades\Password::broker('invites')->createToken($boss);
        $this->check('Uitnodigingslink is geldig', \Illuminate\Support\Facades\Password::broker('invites')->tokenExists($boss, $token));
        $mail = new \App\Mail\AccessLink($boss, 'https://atlas.malimedia.be/test', 'invite');
        $this->check('Uitnodiging in de taal van de gebruiker (Frans)', str_contains($mail->render(), 'Choisir mon mot de passe') || str_contains($mail->render(), 'mot de passe'));
        $this->check('Uitnodiging bevat geen interne gegevens', ! str_contains($mail->render(), 'Glenaki'));
        app()->setLocale('nl');
    }

    /** Rendert de klantweergave zoals de gebruiker ze zou krijgen; null als de toegang geweigerd wordt. */
    private function renderInternal(User $u, Plan $plan): ?string
    {
        Auth::login($u);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $req = \Illuminate\Http\Request::create('/plannen/'.$plan->id, 'GET');
        $req->setUserResolver(fn () => $u);
        app()->instance('request', $req);
        try {
            return app(\App\Http\Controllers\PlanController::class)->show($req, $plan->fresh())->render();
        } catch (\Throwable $e) {
            $this->line('   '.$e->getMessage());

            return null;
        } finally {
            Auth::logout();
        }
    }

    private function render(User $u, Plan $plan): ?string
    {
        Auth::login($u);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $req = \Illuminate\Http\Request::create('/mijn/plannen/'.$plan->id, 'GET');
        $req->setUserResolver(fn () => $u);
        app()->instance('request', $req);
        try {
            $view = app(\App\Http\Controllers\PortalController::class)->plan($req, $plan->fresh());

            return $view->render();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
            return null;
        } finally {
            Auth::logout();
        }
    }
}
