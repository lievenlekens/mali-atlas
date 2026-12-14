<?php

namespace App\Console\Commands;

use App\Services\ExactOnline;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Test van de Exact-koppeling (alleen lezen): status, leverancier en recente inkoopfacturen. */
class ExactTest extends Command
{
    protected $signature = 'atlas:exact-test {leverancier=Glenaki}';

    protected $description = 'Kijk na of Atlas Exact Online kan lezen (verandert niets)';

    public function handle(): int
    {
        $this->line('App ingesteld: '.(ExactOnline::configured() ? 'ja' : 'nee'));
        $c = ExactOnline::connection();
        $this->line('Gekoppeld: '.($c && $c->division ? 'ja, administratie '.$c->division.' '.$c->division_name : 'nee'));
        if (! ExactOnline::connected()) {
            return self::FAILURE;
        }
        try {
            try {
                $p = ExactOnline::get('cashflow/Payments', ['$top' => 1]);
                $this->line('Betalingen leesbaar: ja'.(isset($p[0]['InvoiceNumber']) ? '' : ' (zonder InvoiceNumber)'));
            } catch (\Throwable $e) {
                $this->line('Betalingen: '.$e->getMessage());
            }
            $s = ExactOnline::suppliers($this->argument('leverancier'));
            $this->line('Leveranciers gevonden: '.count($s).($s ? ' ('.collect($s)->pluck('Name')->join(', ').')' : ''));
            if ($s) {
                $raw = ExactOnline::get('cashflow/Payments', ['$filter' => "Account eq guid'".$s[0]['ID']."'", '$top' => 1, '$select' => 'EntryNumber,Status,EndDate,EndPeriod,EndYear,Modified']);
                $this->line('Voorbeeld betaling: '.json_encode(array_diff_key($raw[0] ?? [], ['__metadata' => 1])));
            }
            $inv = $s ? ExactOnline::purchaseInvoices(array_column($s, 'ID'), Carbon::now()->subMonths(18)) : [];
            $this->line('Inkoopfacturen laatste 18 maanden: '.count($inv));
            foreach (array_slice($inv, 0, 8) as $i) {
                $this->line(sprintf('  %s · hun nr %s · € %s excl. btw · %s', $i['date']?->format('d-m-Y'), $i['their_ref'] ?: '–', number_format($i['amount'], 2, ',', '.'), $i['open'] ? 'open' : 'betaald'.($i['paid_on'] ? ' op '.$i['paid_on']->format('d-m-Y') : '')));
            }
        } catch (\Throwable $e) {
            $this->error('Fout: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
