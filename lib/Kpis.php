<?php

namespace FriendsOfRedaxo\Matomo;

use rex_config;

/**
 * Kennzahlen der Übersicht: Katalog, Auswahl je Website und Berechnung aus Matomo-Antworten.
 *
 * Quellen (je benötigter Quelle eine Anfrage pro Website und Zeitraum):
 *  summary   VisitsSummary.get (immer geladen)
 *  actions   Actions.get (Seitenaufrufe, Downloads, ausgehende Links, Suchen)
 *  frequency VisitFrequency.get (neue und wiederkehrende Besuche)
 *  referrers Referrers.getReferrerType (Anteile der Herkunft)
 *
 * Konfiguration (rex_config matomo/kpis): ['default' => [keys], 'sites' => [idsite => [keys]]]
 */
final class Kpis
{
    public const CONFIG_KEY = 'kpis';

    /** Bisherige Kacheln der Übersicht: Standard, solange nichts eingestellt ist. */
    public const DEFAULT = ['visits', 'unique', 'actions', 'bounce_rate', 'avg_time', 'actions_per_visit', 'converted', 'conversion_rate'];

    /**
     * key => [Quelle, Format, invertiert (weniger ist besser)]
     * Format: int, pct, dec, duration
     */
    public const CATALOG = [
        'visits' => ['summary', 'int', false],
        'unique' => ['summary', 'int', false],
        'actions' => ['summary', 'int', false],
        'bounce_rate' => ['summary', 'pct', true],
        'avg_time' => ['summary', 'duration', false],
        'actions_per_visit' => ['summary', 'dec', false],
        'converted' => ['summary', 'int', false],
        'conversion_rate' => ['summary', 'pct', false],
        'pageviews' => ['actions', 'int', false],
        'uniq_pageviews' => ['actions', 'int', false],
        'downloads' => ['actions', 'int', false],
        'outlinks' => ['actions', 'int', false],
        'searches' => ['actions', 'int', false],
        'new_visits' => ['frequency', 'int', false],
        'returning_rate' => ['frequency', 'pct', false],
        'share_search' => ['referrers', 'pct', false],
        'share_social' => ['referrers', 'pct', false],
        'share_websites' => ['referrers', 'pct', false],
        'share_direct' => ['referrers', 'pct', false],
        'share_campaigns' => ['referrers', 'pct', false],
    ];

    /** Matomo-Bezeichnungen der Herkunftsarten (Referrers.getReferrerType liefert sie englisch) */
    private const REFERRER_TYPES = [
        'share_search' => 'Search Engines',
        'share_social' => 'Social Networks',
        'share_websites' => 'Websites',
        'share_direct' => 'Direct Entry',
        'share_campaigns' => 'Campaigns',
    ];

    /** @return array{default: list<string>, sites: array<int, list<string>>} */
    public static function config(): array
    {
        $c = rex_config::get('matomo', self::CONFIG_KEY, []);
        $c = is_array($c) ? $c : [];
        $default = self::clean((array) ($c['default'] ?? []));
        $sites = [];
        foreach ((array) ($c['sites'] ?? []) as $id => $keys) {
            $keys = self::clean((array) $keys);
            if ([] !== $keys) {
                $sites[(int) $id] = $keys;
            }
        }
        return ['default' => [] !== $default ? $default : self::DEFAULT, 'sites' => $sites];
    }

    /**
     * Kennzahlen für eine Auswahl von Websites: eine Website mit eigener Auswahl → deren Auswahl, sonst Standard.
     *
     * @param list<int> $siteIds
     * @return list<string>
     */
    public static function forSites(array $siteIds): array
    {
        $c = self::config();
        if (1 === count($siteIds) && isset($c['sites'][$siteIds[0]])) {
            return $c['sites'][$siteIds[0]];
        }
        return $c['default'];
    }

    /** @param list<string> $keys @return list<string> Quellen außer summary */
    public static function sources(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $source = self::CATALOG[$key][0] ?? 'summary';
            if ('summary' !== $source) {
                $out[$source] = true;
            }
        }
        return array_keys($out);
    }

    /** Anfrage für eine Quelle */
    public static function request(string $source, int $siteId, array $range): array
    {
        return match ($source) {
            'actions' => ['method' => 'Actions.get', 'idSite' => $siteId] + $range,
            'frequency' => ['method' => 'VisitFrequency.get', 'idSite' => $siteId] + $range,
            'referrers' => ['method' => 'Referrers.getReferrerType', 'idSite' => $siteId] + $range,
            default => ['method' => 'VisitsSummary.get', 'idSite' => $siteId] + $range,
        };
    }

    /**
     * Rohwerte (summierbar) aus einer Quellen-Antwort.
     *
     * @param mixed $result
     * @return array<string, int>
     */
    public static function raw(string $source, $result): array
    {
        $r = is_array($result) ? $result : [];
        switch ($source) {
            case 'actions':
                return [
                    'pageviews' => (int) ($r['nb_pageviews'] ?? 0),
                    'uniq_pageviews' => (int) ($r['nb_uniq_pageviews'] ?? 0),
                    'downloads' => (int) ($r['nb_downloads'] ?? 0),
                    'outlinks' => (int) ($r['nb_outlinks'] ?? 0),
                    'searches' => (int) ($r['nb_searches'] ?? 0),
                ];
            case 'frequency':
                return [
                    'new_visits' => (int) ($r['nb_visits_new'] ?? 0),
                    'returning_visits' => (int) ($r['nb_visits_returning'] ?? 0),
                ];
            case 'referrers':
                $out = ['ref_total' => 0];
                foreach (self::REFERRER_TYPES as $key => $label) {
                    $out['ref_' . $key] = 0;
                }
                foreach ($r as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $visits = (int) ($row['nb_visits'] ?? 0);
                    $out['ref_total'] += $visits;
                    $key = array_search((string) ($row['label'] ?? ''), self::REFERRER_TYPES, true);
                    if (false !== $key) {
                        $out['ref_' . $key] += $visits;
                    }
                }
                return $out;
        }
        return [];
    }

    /**
     * Werte der gewählten Kennzahlen aus summierten Rohwerten und den Besuchskennzahlen.
     *
     * @param list<string> $keys
     * @param array<string, int|float> $summary Ergebnis von MatomoStatsApi::finish()
     * @param array<string, int> $raw summierte Rohwerte der Zusatzquellen
     * @return array<string, int|float>
     */
    public static function values(array $keys, array $summary, array $raw): array
    {
        $out = [];
        foreach ($keys as $key) {
            if ('summary' === (self::CATALOG[$key][0] ?? '')) {
                $out[$key] = $summary[$key] ?? 0;
                continue;
            }
            if (isset(self::REFERRER_TYPES[$key])) {
                $total = (int) ($raw['ref_total'] ?? 0);
                $out[$key] = $total > 0 ? round(((int) ($raw['ref_' . $key] ?? 0) / $total) * 100, 1) : 0;
                continue;
            }
            if ('returning_rate' === $key) {
                $all = (int) ($raw['new_visits'] ?? 0) + (int) ($raw['returning_visits'] ?? 0);
                $out[$key] = $all > 0 ? round(((int) ($raw['returning_visits'] ?? 0) / $all) * 100, 1) : 0;
                continue;
            }
            $out[$key] = (int) ($raw[$key] ?? 0);
        }
        return $out;
    }

    /** @param array<int|string, mixed> $keys @return list<string> */
    private static function clean(array $keys): array
    {
        return array_values(array_filter(array_map('strval', $keys), static fn (string $k): bool => isset(self::CATALOG[$k])));
    }
}
