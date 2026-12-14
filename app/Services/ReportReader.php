<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Leest de tabel uit een export van Meta, Google Ads of TikTok (CSV of Excel) en
 * haalt per campagne de cijfers eruit. Niets wordt bewaard: dit is alleen een voorstel.
 */
class ReportReader
{
    private const COLUMNS = [
        'name' => ['campaign name', 'campagnenaam', 'campaign', 'campagne', 'ad set name', 'naam advertentieset', 'advertentieset', 'ad group', 'advertentiegroep', 'kanaal', 'channel'],
        'impressions' => ['impressions', 'impressies', 'weergaven', 'vertoningen', 'impr.', 'impr', 'views', 'video views', 'videoweergaven'],
        'clicks' => ['link clicks', 'linkklikken', 'clicks', 'klikken', 'kliks', 'clicks (all)', 'klikken (alle)', 'clicks (destination)'],
        'reach' => ['reach', 'bereik'],
        'spend' => ['amount spent (eur)', 'amount spent', 'bedrag besteed (eur)', 'bedrag besteed', 'besteed bedrag', 'cost', 'kosten', 'spend', 'total cost', 'totale kosten', 'uitgaven'],
    ];

    /** @return array<int, array<string, string>> rijen met kolomnaam => waarde */
    public static function table(string $path, string $ext): array
    {
        $rows = $ext === 'xlsx' ? self::xlsx($path) : self::csv($path);
        // Kopregel zoeken: de eerste rij met minstens twee herkende kolommen (Google Ads zet er titelregels boven)
        foreach ($rows as $i => $r) {
            $known = 0;
            foreach ($r as $cell) {
                $known += self::field((string) $cell) ? 1 : 0;
            }
            if ($known >= 2) {
                $head = array_map(fn ($c) => trim((string) $c), $r);
                $out = [];
                foreach (array_slice($rows, $i + 1) as $row) {
                    if (count(array_filter($row, fn ($c) => trim((string) $c) !== '')) === 0) {
                        continue;
                    }
                    $assoc = [];
                    foreach ($head as $k => $h) {
                        if ($h !== '') {
                            $assoc[$h] = trim((string) ($row[$k] ?? ''));
                        }
                    }
                    $out[] = $assoc;
                }

                return $out;
            }
        }
        throw new RuntimeException('In dit bestand vond Atlas geen kolommen zoals impressies, klikken of kosten.');
    }

    public static function field(string $header): ?string
    {
        $h = mb_strtolower(trim(preg_replace('/\s+/', ' ', $header)));
        foreach (self::COLUMNS as $field => $names) {
            if (in_array($h, $names, true)) {
                return $field;
            }
        }

        return null;
    }

    /** Getal uit "1.234,56", "1,234.56", "€ 1.234" of "12 345". */
    public static function number(string $v): ?float
    {
        $v = trim(str_replace(["\u{a0}", ' ', '€', 'EUR', '%'], '', $v));
        if ($v === '' || $v === '--' || $v === '-') {
            return null;
        }
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $v) || preg_match('/^-?\d+,\d+$/', $v)) {
            $v = str_replace(['.', ','], ['', '.'], $v);
        } else {
            $v = str_replace(',', '', $v);
        }

        return is_numeric($v) ? (float) $v : null;
    }

    /**
     * Cijfers per campagne. Totaalregels worden overgeslagen.
     * @return array<int, array{name: string, impressions: ?int, clicks: ?int, reach: ?int, spend: ?float}>
     */
    public static function campaigns(array $table): array
    {
        $map = [];
        foreach (array_keys($table[0] ?? []) as $h) {
            if (($f = self::field($h)) && ! isset($map[$f])) {
                $map[$f] = $h;
            }
        }
        $out = [];
        foreach ($table as $r) {
            $name = isset($map['name']) ? $r[$map['name']] : 'Alles';
            if ($name === '' || preg_match('/^(total|totaal|totals|totalen|resultaten|results)\b/i', $name)) {
                continue;
            }
            $row = $out[$name] ?? ['name' => $name, 'impressions' => null, 'clicks' => null, 'reach' => null, 'spend' => null];
            foreach (['impressions', 'clicks', 'reach', 'spend'] as $f) {
                if (isset($map[$f]) && ($n = self::number($r[$map[$f]] ?? '')) !== null) {
                    $row[$f] = ($row[$f] ?? 0) + $n;
                }
            }
            $out[$name] = $row;
        }
        foreach ($out as &$r) {
            foreach (['impressions', 'clicks', 'reach'] as $f) {
                $r[$f] = $r[$f] === null ? null : (int) round($r[$f]);
            }
            $r['spend'] = $r['spend'] === null ? null : round($r['spend'], 2);
        }

        return array_values(array_filter($out, fn ($r) => $r['impressions'] || $r['clicks'] || $r['spend'] || $r['reach']));
    }

    private static function csv(string $path): array
    {
        $raw = file_get_contents($path);
        // Google Ads exporteert vaak UTF-16
        if (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF")) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-16');
        } elseif (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $lines = preg_split('/\r\n|\n|\r/', $raw);
        $sample = implode("\n", array_slice($lines, 0, 10));
        $delim = collect(["\t", ';', ','])->sortByDesc(fn ($d) => substr_count($sample, $d))->first();
        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $rows[] = str_getcsv($line, $delim);
            }
        }

        return $rows;
    }

    private static function xlsx(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Excel lezen kan niet op deze server. Sla het rapport op als CSV en laad het opnieuw op.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Het Excelbestand kon niet geopend worden.');
        }
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $sx = simplexml_load_string($xml);
            foreach ($sx->si as $si) {
                $shared[] = isset($si->t) ? (string) $si->t : implode('', array_map('strval', $si->xpath('.//*[local-name()="t"]')));
            }
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheet === false) {
            throw new RuntimeException('Geen werkblad gevonden in het Excelbestand.');
        }
        $sx = simplexml_load_string($sheet);
        $rows = [];
        foreach ($sx->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $ref = (string) $c['r'];
                $col = 0;
                foreach (str_split(preg_replace('/\d/', '', $ref)) as $ch) {
                    $col = $col * 26 + (ord($ch) - 64);
                }
                $type = (string) $c['t'];
                $v = $type === 'inlineStr' ? (string) $c->is->t : (string) $c->v;
                if ($type === 's') {
                    $v = $shared[(int) $v] ?? '';
                } elseif (! in_array($type, ['inlineStr', 'str', 'b'], true) && is_numeric($v)) {
                    // Excel bewaart getallen als 1234.5; zonder duizendtallen doorgeven zodat 0.123 geen 123 wordt
                    $v = str_replace('.', ',', (string) (float) $v);
                }
                $cells[$col - 1] = $v;
            }
            $line = [];
            for ($i = 0; $i <= (empty($cells) ? -1 : max(array_keys($cells))); $i++) {
                $line[] = $cells[$i] ?? '';
            }
            $rows[] = $line;
        }

        return $rows;
    }
}
