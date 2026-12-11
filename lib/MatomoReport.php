<?php

namespace FriendsOfRedaxo\Matomo;

use DateTimeImmutable;
use Exception;
use FriendsOfRedaxo\PdfOut\PdfOut;
use IntlDateFormatter;
use rex;
use rex_addon;
use rex_config;
use rex_i18n;

/**
 * Abschnitte der Übersicht (ein-/ausschaltbar) und PDF-Bericht über pdfout.
 *
 * Der Bericht nutzt dieselben Daten wie die Übersicht (MatomoStatsApi::load, mit Cache):
 * Kennzahlen mit Vergleich, Verlauf, Inhalte je Label, Herkunft, Geräte, Länder, Website-Suche, Downloads.
 */
final class MatomoReport
{
    /** Zusätzliche Abschnitte der Übersicht */
    public const CARDS = ['content', 'search', 'downloads', 'outlinks'];

    private const CARD_DEFAULTS = ['content' => true, 'search' => true, 'downloads' => true, 'outlinks' => false];

    /** Einträge je Label im Bericht */
    private const ROWS_PER_LABEL = 10;

    /** Einträge je Liste (Suche, Downloads, Links) im Bericht */
    private const ROWS_PER_LIST = 10;

    /** @return array<string, bool> */
    public static function cards(): array
    {
        $c = rex_config::get('matomo', 'cards', []);
        $c = is_array($c) ? $c : [];
        $out = [];
        foreach (self::CARDS as $card) {
            $out[$card] = array_key_exists($card, $c) ? (bool) $c[$card] : self::CARD_DEFAULTS[$card];
        }
        return $out;
    }

    public static function available(): bool
    {
        return rex_addon::exists('pdfout') && rex_addon::get('pdfout')->isAvailable() && class_exists(PdfOut::class);
    }

    /**
     * Bericht als HTML (für pdfout/dompdf: Tabellen, keine Flexbox, keine Webfonts).
     *
     * @param list<array<string, mixed>> $sites
     * @throws Exception
     */
    public static function html(array $sites, string $range): string
    {
        $addon = rex_addon::get('matomo');
        $t = static fn (string $key, string ...$p): string => $addon->i18n($key, ...$p); // i18n() escapt bereits
        $load = static fn (string $part): array => MatomoStatsApi::load($part, $range, $sites)['data'];

        $summary = $load('summary');
        $chart = $load('chart');
        $cards = self::cards();
        $content = $cards['content'] ? $load('content') : null;
        $referrers = $load('referrers');
        $devices = $load('devices');
        $countries = $load('countries');
        $search = $cards['search'] ? $load('search') : null;
        $downloads = $cards['downloads'] ? $load('downloads') : null;
        $outlinks = $cards['outlinks'] ? $load('outlinks') : null;

        $title = trim((string) rex_config::get('matomo', 'report_title', ''));
        $title = '' !== $title ? $title : $addon->i18n('matomo_report_default_title');
        $footer = trim((string) rex_config::get('matomo', 'report_footer', ''));
        $hosts = implode(', ', array_map(static fn (array $s): string => (string) (parse_url((string) ($s['main_url'] ?? ''), PHP_URL_HOST) ?: $s['name']), $sites));
        $period = self::periodText($range);
        $now = self::date(new DateTimeImmutable(), IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT);

        $h = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' . self::css() . '</style></head><body>';
        $h .= '<div class="footer">' . rex_escape($footer) . ('' !== $footer ? ' · ' : '') . $t('matomo_report_page') . ' <span class="pagenum"></span></div>';
        $h .= '<h1>' . rex_escape($title) . '</h1>';
        $h .= '<p class="meta"><strong>' . rex_escape($hosts) . '</strong><br>' . rex_escape($period) . '<br>' . $t('matomo_report_created', $now) . '</p>';

        // Kennzahlen: Kacheln in einer Tabelle (4 je Zeile)
        $h .= '<h2>' . $t('matomo_report_kpis') . '</h2><table class="kpis"><tr>';
        foreach (array_values($summary['tiles'] ?? []) as $i => $tile) {
            if ($i > 0 && 0 === $i % 4) {
                $h .= '</tr><tr>';
            }
            // eindeutige Besucher gibt es nur für Kalenderperioden
            $noValue = 'unique' === $tile['key'] && false === ($summary['has_unique'] ?? true);
            $h .= '<td><div class="v">' . ($noValue ? '–' : self::format($tile['value'], $tile['format'])) . '</div><div class="l">' . $t('matomo_kpi_' . $tile['key']) . '</div><div class="d">' . ($noValue ? '<span class="same">' . $t('matomo_kpi_unique_help') . '</span>' : self::delta((float) $tile['value'], (float) $tile['previous'], (bool) $tile['invert'])) . '</div></td>';
        }
        $h .= '</tr></table><p class="hint">' . $t('matomo_report_vs_previous') . '</p>';

        // Verlauf als Säulen
        $values = array_map('intval', $chart['visits'] ?? []);
        if ([] !== $values && max($values) > 0) {
            $max = max($values);
            $h .= '<h2>' . $t('matomo_report_trend') . '</h2><table class="cols"><tr>';
            $width = number_format(100 / count($values), 3, '.', '');
            foreach ($values as $v) {
                $h .= '<td style="width:' . $width . '%"><div class="bar" style="height:' . max(1, (int) round($v / $max * 90)) . 'px"></div></td>';
            }
            // Achse: Beschriftung je Gruppe über mehrere Säulen (gleich breite Säulen)
            $labels = $chart['labels'] ?? [];
            $h .= '</tr><tr class="axis">';
            $step = max(1, (int) ceil(count($values) / 8));
            for ($i = 0, $n = count($values); $i < $n; $i += $step) {
                $h .= '<td colspan="' . min($step, $n - $i) . '">' . rex_escape(self::shortLabel((string) ($labels[$i] ?? ''), (string) ($chart['kind'] ?? 'day'))) . '</td>';
            }
            $h .= '</tr></table><p class="hint">' . $t('matomo_report_trend_hint', number_format($max, 0, ',', '.')) . '</p>';
        }

        // Inhalte je Label
        if (null !== $content && [] !== ($content['rows'] ?? [])) {
            $h .= '<h2>' . $t('matomo_report_content') . '</h2>';
            $h .= self::table([$t('matomo_report_label'), $t('matomo_ov_hits'), $t('matomo_report_share')], array_map(static function (array $l) use ($content, $addon): array {
                $total = array_sum(array_column($content['labels'], 'hits')) ?: 1;
                return ['' !== $l['label'] ? rex_escape($l['label']) : $addon->i18n('matomo_content_unlabeled'), number_format($l['hits'], 0, ',', '.'), number_format($l['hits'] / $total * 100, 1, ',', '.') . ' %'];
            }, $content['labels']), [false, true, true]);
            foreach ($content['labels'] as $label) {
                $rows = array_values(array_filter($content['rows'], static fn (array $r): bool => $r['label'] === $label['label']));
                $rows = array_slice($rows, 0, self::ROWS_PER_LABEL);
                if ([] === $rows) {
                    continue;
                }
                $h .= '<h3>' . $t('matomo_report_top', '' !== $label['label'] ? $label['label'] : $addon->i18n('matomo_content_unlabeled')) . '</h3>';
                $h .= self::table([$t('matomo_report_title'), $t('matomo_ov_hits'), $t('matomo_ov_visits'), $t('matomo_report_avg_time')], array_map(static fn (array $r): array => [
                    '' !== $r['title'] ? '<strong>' . rex_escape($r['title']) . '</strong><br><span class="url">' . rex_escape($r['path']) . '</span>' : '<strong class="path">' . rex_escape($r['path']) . '</strong>',
                    number_format($r['hits'], 0, ',', '.'),
                    number_format($r['visits'], 0, ',', '.'),
                    self::duration((int) $r['avg_time']),
                ], $rows), [false, true, true, true]);
            }
        }

        // Herkunft, Geräte, Länder
        $h .= '<h2>' . $t('matomo_ov_referrers') . '</h2>' . self::shares($referrers['types'] ?? [], 'visits', static fn (array $r): string => $r['label']);
        if ([] !== ($referrers['websites'] ?? [])) {
            $h .= '<h3>' . $t('matomo_ov_referrer_websites') . '</h3>' . self::shares($referrers['websites'], 'visits', static fn (array $r): string => $r['label']);
        }
        $h .= '<table class="two"><tr><td><h2>' . $t('matomo_ov_devices') . '</h2>' . self::shares($devices['rows'] ?? [], 'visits', static fn (array $r): string => $r['label']) . '</td>'
            . '<td><h2>' . $t('matomo_ov_countries') . '</h2>' . self::shares($countries['rows'] ?? [], 'visits', static fn (array $r): string => $r['label']) . '</td></tr></table>';

        foreach (['search' => $search, 'downloads' => $downloads, 'outlinks' => $outlinks] as $key => $list) {
            if (null !== $list && [] !== ($list['rows'] ?? [])) {
                $h .= '<h2>' . $t('matomo_card_' . $key) . '</h2>' . self::table([$t('matomo_report_entry'), $t('search' === $key ? 'matomo_ov_visits' : 'matomo_ov_hits')], array_map(static fn (array $r): array => ['<span class="entry">' . rex_escape((string) preg_replace('#^https?://(www\.)?#', '', $r['label'])) . '</span>', number_format($r['value'], 0, ',', '.')], array_slice($list['rows'], 0, self::ROWS_PER_LIST)), [false, true]);
            }
        }

        return $h . '</body></html>';
    }

    /**
     * PDF erzeugen und senden.
     *
     * @param list<array<string, mixed>> $sites
     * @throws Exception
     */
    public static function send(array $sites, string $range): never
    {
        if (!self::available()) {
            throw new Exception('pdfout ist nicht verfügbar');
        }
        $hosts = implode('-', array_map(static fn (array $s): string => (string) (parse_url((string) ($s['main_url'] ?? ''), PHP_URL_HOST) ?: $s['idsite']), $sites));
        $name = 'matomo-' . (1 === count($sites) ? $hosts : 'alle') . '-' . $range . '-' . date('Y-m-d');
        $html = self::html($sites, $range);
        $pdf = PdfOut::create();
        if (method_exists($pdf, 'download')) {
            $pdf->html($html)->paper('A4', 'portrait')->download($name . '.pdf');
        }
        // ältere pdfout-Versionen
        $pdf->setName($name)->setHtml($html)->setPaperSize('A4', 'portrait')->setAttachment(true)->run();
        exit;
    }

    private static function css(): string
    {
        return '@page{margin:18mm 16mm 20mm 16mm}body{font-family:"DejaVu Sans",sans-serif;font-size:9.5pt;color:#222}'
            . 'h1{font-size:18pt;margin:0 0 4pt;color:#1d4f7a}h2{font-size:12pt;margin:16pt 0 6pt;color:#1d4f7a;border-bottom:1px solid #c9d6e2;padding-bottom:3pt}'
            . 'h3{font-size:10pt;margin:10pt 0 4pt}.meta{color:#555;margin:0 0 6pt}.hint{color:#777;font-size:8pt;margin:3pt 0 0}'
            . '.footer{position:fixed;bottom:-12mm;left:0;right:0;font-size:7.5pt;color:#888;text-align:right}.pagenum:before{content:counter(page)}'
            . 'table{border-collapse:collapse;width:100%}.kpis td{width:25%;border:1px solid #dde5ec;padding:6pt;vertical-align:top}'
            . '.kpis .v{font-size:15pt;font-weight:bold}.kpis .l{color:#444}.kpis .d{font-size:8pt;margin-top:2pt}.up{color:#2e7d32}.down{color:#c62828}.same{color:#777}'
            . '.cols{table-layout:fixed}.cols td{vertical-align:bottom;padding:0 1px;height:92px}.cols .bar{background:#2f7fcf;width:100%}.cols .axis td{height:auto;font-size:6.5pt;color:#777;vertical-align:top;text-align:left;white-space:nowrap}'
            . '.list th{background:#eef3f7;text-align:left;padding:4pt;font-size:8.5pt}.list td{border-bottom:1px solid #e6ecf1;padding:4pt;vertical-align:top}.list .num,.num{text-align:right;white-space:nowrap}'
            . '.url{color:#777;font-size:7.5pt}.path{font-size:8.5pt;word-break:break-all}.entry{font-size:8.5pt;color:#333}.share td{padding:2pt 4pt;border-bottom:1px solid #f0f3f6}.share .b{width:45%}.share .b div{background:#2f7fcf;height:7pt}'
            . '.two td{width:50%;vertical-align:top;padding-right:10pt}';
    }

    /**
     * @param list<string> $head
     * @param list<list<string>> $rows bereits escaped
     * @param list<bool> $num
     */
    private static function table(array $head, array $rows, array $num): string
    {
        $h = '<table class="list"><thead><tr>';
        foreach ($head as $i => $c) {
            $h .= '<th' . (($num[$i] ?? false) ? ' class="num"' : '') . '>' . $c . '</th>';
        }
        $h .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $h .= '<tr>';
            foreach ($row as $i => $c) {
                $h .= '<td' . (($num[$i] ?? false) ? ' class="num"' : '') . '>' . $c . '</td>';
            }
            $h .= '</tr>';
        }
        return $h . '</tbody></table>';
    }

    /** @param list<array<string, mixed>> $rows */
    private static function shares(array $rows, string $value, callable $label): string
    {
        $total = array_sum(array_map(static fn (array $r): int => (int) ($r[$value] ?? 0), $rows)) ?: 1;
        $h = '<table class="share">';
        foreach (array_slice($rows, 0, 8) as $r) {
            $pct = (int) ($r[$value] ?? 0) / $total * 100;
            $h .= '<tr><td>' . rex_escape((string) $label($r)) . '</td><td class="b"><div style="width:' . max(1, (int) round($pct)) . '%"></div></td><td class="num">' . number_format((int) ($r[$value] ?? 0), 0, ',', '.') . '</td><td class="num">' . number_format($pct, 1, ',', '.') . ' %</td></tr>';
        }
        return $h . '</table>';
    }

    private static function format(float|int $value, string $format): string
    {
        return match ($format) {
            'pct' => number_format((float) $value, 1, ',', '.') . ' %',
            'dec' => number_format((float) $value, 1, ',', '.'),
            'duration' => self::duration((int) $value),
            default => number_format((float) $value, 0, ',', '.'),
        };
    }

    private static function delta(float $cur, float $prev, bool $invert): string
    {
        if ($prev <= 0) {
            return '<span class="same">–</span>';
        }
        $pct = ($cur - $prev) / $prev * 100;
        $good = $invert ? $pct < 0 : $pct > 0;
        $cls = abs($pct) < 0.05 ? 'same' : ($good ? 'up' : 'down');
        return '<span class="' . $cls . '">' . ($pct > 0 ? '+' : '') . number_format($pct, 1, ',', '.') . ' %</span>';
    }

    private static function duration(int $sec): string
    {
        return sprintf('%02d:%02d', intdiv($sec, 60), $sec % 60);
    }

    private static function shortLabel(string $label, string $kind): string
    {
        if (1 === preg_match('/^(\d{4})-(\d{2})(?:-(\d{2}))?$/', $label, $m)) {
            return 'month' === $kind || !isset($m[3]) ? $m[2] . '/' . substr($m[1], 2) : $m[3] . '.' . $m[2] . '.';
        }
        return $label;
    }

    /** Zeitraum lesbar, z. B. „Letzte 30 Tage (10.11.2026 – 09.12.2026)“ */
    private static function periodText(string $range): string
    {
        $addon = rex_addon::get('matomo');
        $r = MatomoStatsApi::resolveRange($range)['current'];
        $label = $addon->i18n('matomo_range_' . $range);
        $date = $r['date'];
        if ('range' === $r['period'] && str_contains($date, ',')) {
            [$a, $b] = explode(',', $date);
            return $label . ' (' . self::date(new DateTimeImmutable($a)) . ' – ' . self::date(new DateTimeImmutable($b)) . ')';
        }
        $d = new DateTimeImmutable($date);
        return match ($r['period']) {
            'month' => $label . ' (' . self::date($d->modify('first day of this month')) . ' – ' . self::date(min($d->modify('last day of this month'), new DateTimeImmutable('today'))) . ')',
            'week' => $label . ' (' . self::date($d->modify('monday this week')) . ' – ' . self::date(min($d->modify('sunday this week'), new DateTimeImmutable('today'))) . ')',
            'year' => $label . ' (' . $d->format('Y') . ')',
            default => $label . ' (' . self::date($d) . ')',
        };
    }

    private static function date(DateTimeImmutable $d, int $dateType = IntlDateFormatter::MEDIUM, int $timeType = IntlDateFormatter::NONE): string
    {
        $locale = rex_i18n::getLocale();
        if (class_exists(IntlDateFormatter::class)) {
            $f = new IntlDateFormatter($locale, $dateType, $timeType, date_default_timezone_get());
            $out = $f->format($d);
            if (false !== $out) {
                return $out;
            }
        }
        return $d->format(IntlDateFormatter::NONE === $timeType ? 'd.m.Y' : 'd.m.Y H:i');
    }
}
