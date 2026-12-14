<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Leest een maandrapport in PowerPoint (pptx): de tabellen per campagne, de TikTok-kerncijfers,
 * de totalen op de eerste dia en de advertentiebeelden. Atlas stelt alleen voor; het team bevestigt.
 *
 * Controles die het rapport zelf tegenspreken worden als waarschuwing teruggegeven
 * (totaal op dia 1 tegenover de som van de campagnes, verschoven kolommen, detaildia met andere cijfers).
 */
class PptxReport
{
    private const A = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const P = 'http://schemas.openxmlformats.org/presentationml/2006/main';

    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const MONTHS = ['january' => 1, 'jan' => 1, 'januari' => 1, 'janvier' => 1, 'february' => 2, 'feb' => 2, 'februari' => 2, 'février' => 2, 'march' => 3, 'maart' => 3, 'mars' => 3,
        'april' => 4, 'avril' => 4, 'may' => 5, 'mei' => 5, 'mai' => 5, 'june' => 6, 'juni' => 6, 'juin' => 6, 'july' => 7, 'juli' => 7, 'juillet' => 7, 'august' => 8, 'aug' => 8, 'augustus' => 8, 'août' => 8,
        'september' => 9, 'sep' => 9, 'sept' => 9, 'septembre' => 9, 'october' => 10, 'oktober' => 10, 'oct' => 10, 'octobre' => 10, 'november' => 11, 'nov' => 11, 'novembre' => 11, 'december' => 12, 'dec' => 12, 'décembre' => 12];

    private ZipArchive $zip;

    /** @var array<int, array{texts: array<int,string>, tables: array<int, array<int, array<int,string>>>, images: array<int,string>}> */
    private array $slides = [];

    public function __construct(private string $path)
    {
        $this->zip = new ZipArchive;
        if ($this->zip->open($path) !== true) {
            throw new RuntimeException('Dit PowerPoint-bestand kan Atlas niet openen.');
        }
        $names = [];
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $n = $this->zip->getNameIndex($i);
            if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $n, $m)) {
                $names[(int) $m[1]] = $n;
            }
        }
        ksort($names);
        foreach ($names as $no => $name) {
            $this->slides[$no] = $this->readSlide($name);
        }
    }

    public function __destruct()
    {
        $this->zip->close();
    }

    private function readSlide(string $name): array
    {
        $dom = new DOMDocument;
        @$dom->loadXML((string) $this->zip->getFromName($name), LIBXML_NONET);
        $x = new DOMXPath($dom);
        $x->registerNamespace('a', self::A);
        $x->registerNamespace('p', self::P);
        $x->registerNamespace('r', self::R);
        $texts = [];
        foreach ($x->query('//p:txBody/a:p') as $p) {
            $t = trim(preg_replace('/\s+/u', ' ', implode('', array_map(fn ($n) => $n->nodeValue, iterator_to_array($x->query('.//a:t', $p))))));
            if ($t !== '') {
                $texts[] = $t;
            }
        }
        $tables = [];
        foreach ($x->query('//a:tbl') as $tbl) {
            $rows = [];
            foreach ($x->query('./a:tr', $tbl) as $tr) {
                $rows[] = array_map(fn ($tc) => trim(preg_replace('/\s+/u', ' ', implode(' ', array_map(fn ($n) => $n->nodeValue, iterator_to_array($x->query('.//a:t', $tc)))))), iterator_to_array($x->query('./a:tc', $tr)));
            }
            $tables[] = $rows;
        }
        // Beelden: r:embed-verwijzingen naar ppt/media
        $rels = [];
        $relXml = (string) $this->zip->getFromName(preg_replace('#slides/(slide\d+\.xml)$#', 'slides/_rels/$1.rels', $name));
        if (preg_match_all('/Id="(rId\d+)"[^>]*Target="([^"]+)"/', $relXml, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                $rels[$m[1]] = $m[2];
            }
        }
        $images = [];
        foreach ($x->query('//a:blip/@r:embed') as $attr) {
            $t = $rels[$attr->nodeValue] ?? null;
            if ($t && str_contains($t, 'media/')) {
                $images[] = 'ppt/media/'.basename($t);
            }
        }

        return ['texts' => $texts, 'tables' => $tables, 'images' => array_values(array_unique($images))];
    }

    private static function num(string $v): ?float
    {
        return ReportReader::number($v);
    }

    /** Maand uit de eerste dia ("MAY", "Key Metrics May"). */
    public function month(): ?int
    {
        foreach (array_slice($this->slides, 0, 2) as $s) {
            foreach ($s['texts'] as $t) {
                foreach (preg_split('/[^\p{L}]+/u', mb_strtolower($t)) as $w) {
                    if (isset(self::MONTHS[$w]) && mb_strlen($w) >= 3) {
                        return self::MONTHS[$w];
                    }
                }
            }
        }

        return null;
    }

    private static function marketOf(string $name): string
    {
        return preg_match('/\bLUX?\b|luxemb/i', $name) ? 'Luxemburg' : 'België';
    }

    private static function channelOfCampaign(string $name): ?string
    {
        $n = mb_strtolower($name);

        return match (true) {
            str_contains($n, 'instagram') => 'Instagram video',
            str_contains($n, 'facebook video') => 'Facebook video',
            str_starts_with($n, 'facebook ads'), str_starts_with($n, 'post push') => 'Facebook',
            str_starts_with($n, 'responsive ads'), str_contains($n, 'google') => 'Google Ads',
            str_contains($n, 'tiktok') => 'TikTok',
            default => null,
        };
    }

    /**
     * Campagnes met cijfers, in het formaat van ReportReader::campaigns(), aangevuld met cpm, cpc en een hint voor kanaal en markt.
     *
     * @return array{campaigns: array<int, array>, checks: array<int, string>, month: ?int}
     */
    public function read(): array
    {
        $campaigns = [];
        $checks = [];
        $details = [];
        foreach ($this->slides as $s) {
            foreach ($s['tables'] as $t) {
                if (count($t[0] ?? []) === 2) {
                    $d = [];
                    foreach ($t as $row) {
                        $d[mb_strtolower($row[0])] = self::num($row[1] ?? '');
                    }
                    if (isset($d['views'])) {
                        $details[] = $d;
                    }
                }
            }
        }
        foreach ($this->slides as $no => $s) {
            foreach ($s['tables'] as $t) {
                $hdr = array_map(fn ($h) => mb_strtolower(trim($h)), $t[0] ?? []);
                if (! $hdr || ! str_contains($hdr[0], 'campaign')) {
                    continue;
                }
                foreach (array_slice($t, 1) as $row) {
                    $name = trim($row[0] ?? '');
                    if ($name === '' || preg_match('/^(total|totaal)/i', $name)) {
                        continue;
                    }
                    $d = array_combine(array_slice($hdr, 0, count($row)), array_slice(array_pad($row, count($hdr), ''), 0, count($hdr)));
                    $ch = self::channelOfCampaign($name);
                    if (! $ch) {
                        $checks[] = 'Dia '.$no.': campagne "'.$name.'" niet herkend; kies zelf het kanaal.';
                    }
                    $v = self::num($d['views'] ?? $d['impressions'] ?? '');
                    $c = self::num($d['clicks'] ?? '');
                    $reach = self::num($d['reach'] ?? '');
                    $cpm = isset($d['cpm']) ? self::num($d['cpm']) : null;
                    $cpc = self::num($d['average cpc'] ?? $d['cpc'] ?? '');
                    // Verschoven kolommen: CPM is dan het aantal views; de echte kliks staan op de detaildia met dezelfde views.
                    if ($cpm !== null && $cpm > 100) {
                        $cpm = $c;
                        $det = collect($details)->first(fn ($x) => ($x['views'] ?? null) == $v && isset($x['clicks']));
                        $c = $det['clicks'] ?? null;
                        $checks[] = 'Dia '.$no.': in de tabel van "'.$name.'" zijn de kolommen verschoven. '.($det ? 'Atlas nam de kliks ('.number_format($c, 0, ',', '.').') van de detaildia.' : 'Vul de kliks zelf in.');
                    }
                    $det = collect($details)->first(fn ($x) => ($x['views'] ?? null) == $v);
                    if ($det && isset($det['clicks']) && $c !== null && (int) $det['clicks'] !== (int) $c) {
                        $checks[] = 'Dia '.$no.': "'.$name.'" heeft '.number_format($c, 0, ',', '.').' kliks in de tabel maar '.number_format($det['clicks'], 0, ',', '.').' op de detaildia.';
                    }
                    $campaigns[] = ['name' => $name, 'impressions' => $v !== null ? (int) round($v) : null, 'clicks' => $c !== null ? (int) round($c) : null,
                        'reach' => $reach !== null ? (int) round($reach) : null, 'spend' => null,
                        'cpm' => $cpm !== null && $cpm > 0 && $cpm < 100 ? round($cpm, 3) : null, 'cpc' => $cpc !== null && $cpc > 0 && $cpc < 50 ? round($cpc, 3) : null,
                        'hint' => $ch ? ['channel' => $ch, 'market' => self::marketOf($name)] : null];
                }
            }
            // TikTok: kerncijfers als tekst op de dia
            $tx = $s['texts'];
            if (in_array('Unique reach', $tx, true) && collect($tx)->contains(fn ($t) => stripos($t, 'tiktok') !== false)) {
                $after = function (string $label) use ($tx) {
                    $i = array_search($label, $tx, true);

                    return $i !== false && isset($tx[$i + 1]) ? self::num($tx[$i + 1]) : null;
                };
                $campaigns[] = ['name' => 'TikTok'.(($h = collect($tx)->first(fn ($t) => str_starts_with($t, '@'))) ? ' '.$h : ''), 'impressions' => ($v = $after('Total Views')) !== null ? (int) $v : null,
                    'clicks' => ($c = $after('Total Clicks')) !== null ? (int) $c : null, 'reach' => ($r = $after('Unique reach')) !== null ? (int) $r : null, 'spend' => null,
                    'cpm' => $after('CPM'), 'cpc' => null, 'hint' => ['channel' => 'TikTok', 'market' => 'België']];
            }
        }
        // Totaal op dia 1 tegenover de som van de campagnes
        $first = reset($this->slides)['texts'] ?? [];
        $head = function (string $label) use ($first) {
            $i = array_search($label, $first, true);

            return $i !== false && isset($first[$i + 1]) ? self::num($first[$i + 1]) : null;
        };
        foreach (['Total Views' => 'impressions', 'Total Clicks' => 'clicks'] as $label => $f) {
            $h = $head($label);
            $sum = array_sum(array_map(fn ($c) => $c[$f] ?? 0, $campaigns));
            if ($h !== null && abs($h - $sum) > max(5, $h * 0.0005)) {
                $checks[] = 'Op dia 1 staat '.number_format($h, 0, ',', '.').' '.($f === 'impressions' ? 'views' : 'kliks').', maar de campagnes samen geven '.number_format($sum, 0, ',', '.').' (verschil '.number_format($sum - $h, 0, ',', '.').'). Atlas gebruikt de cijfers per campagne.';
            }
        }

        return ['campaigns' => $campaigns, 'checks' => $checks, 'month' => $this->month()];
    }

    /**
     * Advertentiebeelden: grote beelden die maar één keer in het rapport staan (geen logo's of telefoonkaders), niet effen.
     *
     * @return array<int, array{media: string, channel: ?string, market: ?string, caption: ?string, slide: int}>
     */
    public function creatives(): array
    {
        $use = [];
        foreach ($this->slides as $s) {
            foreach ($s['images'] as $m) {
                $use[$m] = ($use[$m] ?? 0) + 1;
            }
        }
        $out = [];
        $seen = [];
        $lastChannel = null;
        foreach ($this->slides as $no => $s) {
            $all = mb_strtolower(implode(' | ', $s['texts']));
            $channel = match (true) {
                str_contains($all, 'chatgpt') => 'ChatGPT ads',
                str_contains($all, 'instagram') => 'Instagram video',
                str_contains($all, 'facebook video') => 'Facebook video',
                str_contains($all, 'tiktok') => 'TikTok',
                str_contains($all, 'facebook'), str_contains($all, 'social push') => 'Facebook',
                str_contains($all, 'google'), str_contains($all, 'responsive') => 'Google Ads',
                default => $lastChannel,
            };
            $lastChannel = $channel;
            $mk = [];
            if (preg_match('/belgium|belgi|\bbe(nl|fr)\b/i', $all)) {
                $mk[] = 'België';
            }
            if (preg_match('/luxemb|\blux\b/i', $all)) {
                $mk[] = 'Luxemburg';
            }
            $caption = collect($s['texts'])->filter(fn ($t) => mb_strlen($t) >= 30 && mb_strlen($t) <= 300 && ! preg_match('/^(caption|total|key metrics)/i', $t) && preg_match_all('/\d/', $t) < 6)
                ->sortByDesc(fn ($t) => mb_strlen($t))->first();
            $found = [];
            foreach ($s['images'] as $m) {
                if (($use[$m] ?? 0) !== 1) {
                    continue;
                }
                $bin = $this->zip->getFromName($m);
                $info = $bin !== false ? @getimagesizefromstring($bin) : false;
                if (! $info || min($info[0], $info[1]) < 300 || isset($seen[md5($bin)]) || ! self::interesting($bin)) {
                    continue;
                }
                $seen[md5($bin)] = true;
                $found[] = ['media' => $m, 'channel' => $channel, 'market' => count($mk) === 1 ? $mk[0] : null, 'caption' => null, 'slide' => $no];
            }
            // Een tekst hoort maar zeker bij een beeld als er op de dia maar één advertentie staat
            if (count($found) === 1) {
                $found[0]['caption'] = $caption;
            }
            array_push($out, ...$found);
        }

        return $out;
    }

    /** Geen effen vlak (lege kaders in rapporten). */
    private static function interesting(string $bin): bool
    {
        if (! function_exists('imagecreatefromstring')) {
            return true;
        }
        $im = @imagecreatefromstring($bin);
        if (! $im) {
            return false;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $vals = [];
        for ($i = 1; $i < 12; $i++) {
            for ($j = 1; $j < 12; $j++) {
                $c = imagecolorat($im, (int) ($w * $i / 12), (int) ($h * $j / 12));
                $vals[] = (($c >> 16) & 255) * 0.3 + (($c >> 8) & 255) * 0.59 + ($c & 255) * 0.11;
            }
        }
        imagedestroy($im);
        $mean = array_sum($vals) / count($vals);
        $sd = sqrt(array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $vals)) / count($vals));

        return $sd > 18;
    }

    /** Beeld uit het rapport als JPEG van maximaal $max pixels breed of hoog. */
    public function jpeg(string $media, int $max = 1000): ?string
    {
        $bin = $this->zip->getFromName($media);
        if ($bin === false) {
            return null;
        }
        if (! function_exists('imagecreatefromstring')) {
            return $bin;
        }
        $im = @imagecreatefromstring($bin);
        if (! $im) {
            return null;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $s = min(1, $max / max($w, $h));
        $out = imagecreatetruecolor((int) round($w * $s), (int) round($h * $s));
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $im, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        ob_start();
        imagejpeg($out, null, 84);
        $jpg = ob_get_clean();
        imagedestroy($im);
        imagedestroy($out);

        return $jpg;
    }

    /**
     * Marktgemiddelden van de benchmarkdia ("Market-average 2025"): kanaal, kerncijfer, markt, klant.
     *
     * @return array<int, array{channel: string, metric: string, market: ?float, value: ?float, source: string}>
     */
    public function benchmarks(): array
    {
        foreach ($this->slides as $s) {
            $tx = $s['texts'];
            $hdr = collect($tx)->first(fn ($t) => stripos($t, 'market-average') !== false || stripos($t, 'market average') !== false);
            if (! $hdr) {
                continue;
            }
            $start = array_search($hdr, $tx, true) + 2; // na "Market-average 2025" en "Visit Malta <maand>"
            $tokens = array_values(array_filter(array_slice($tx, $start), function ($t) {
                $l = mb_strtolower($t);

                return mb_strlen($t) <= 40 && $l !== 'benchmark' && ! isset(self::MONTHS[$l]);
            }));
            $out = [];
            for ($i = 0; $i + 3 < count($tokens); $i += 4) {
                [$ch, $metric, $market, $value] = array_slice($tokens, $i, 4);
                $m = mb_strtolower($metric);
                $metricKey = str_contains($m, 'cpc') ? 'cpc' : (str_contains($m, 'ctr') ? 'ctr' : (str_contains($m, 'cpm') ? 'cpm' : null));
                $channel = self::channelOfCampaign(str_ireplace([' ads', 'responsive '], [' ', 'responsive ads '], ' '.$ch.' ')) ?? (stripos($ch, 'facebook') !== false ? 'Facebook' : null);
                if (stripos($ch, 'video') !== false) {
                    $channel = stripos($ch, 'instagram') !== false ? 'Instagram video' : 'Facebook video';
                } elseif (stripos($ch, 'facebook') !== false) {
                    $channel = 'Facebook';
                } elseif (stripos($ch, 'google') !== false) {
                    $channel = 'Google Ads';
                } elseif (stripos($ch, 'tiktok') !== false) {
                    $channel = 'TikTok';
                }
                if (! $metricKey || ! $channel) {
                    continue;
                }
                $out[] = ['channel' => $channel, 'metric' => $metricKey, 'market' => self::num($market), 'value' => self::num($value), 'source' => $hdr];
            }

            return $out;
        }

        return [];
    }
}
