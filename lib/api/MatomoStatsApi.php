<?php

namespace FriendsOfRedaxo\Matomo;

use DateInterval;
use DateTimeImmutable;
use Exception;
use rex;
use rex_api_exception;
use rex_api_function;
use rex_config;
use rex_dir;
use rex_file;
use rex_path;
use rex_response;

/**
 * Liefert die Kennzahlen der Übersichtsseite abschnittsweise als JSON, damit die
 * Seite sofort rendert und Matomo-Antworten nachgeladen werden können.
 *
 * Parameter: part (summary|chart|pages|referrers|devices|countries),
 *            site (0 = alle erlaubten Websites), range (today|yesterday|last7|last30|month|year),
 *            refresh=1 erzwingt neue Daten (höchstens einmal pro Minute).
 *
 * Antworten werden serverseitig gecacht (var/cache/addons/matomo/stats), damit wiederholte
 * Aufrufe und der Auto-Refresh Matomo nicht jedes Mal neu archivieren lassen.
 */
class MatomoStatsApi extends rex_api_function
{
    protected $published = false;

    public const RANGES = ['today', 'yesterday', 'week', 'last7', 'last30', 'last90', 'month', 'lastmonth', 'year'];

    /** Cache-Dauer in Sekunden: Zeiträume mit heutigem Tag ändern sich, abgeschlossene nicht. */
    private const TTL_LIVE = 600;
    private const TTL_CLOSED = 21600;
    private const REFRESH_MIN_AGE = 60;

    /** Höchstzahl Adressen je Website für den Inhalts-Browser (nach Aufrufen sortiert) */
    private const CONTENT_LIMIT = 2000;

    public function execute()
    {
        $user = rex::getUser();
        if (null === $user || !$user->hasPerm('matomo[overview]')) {
            throw new rex_api_exception('Keine Berechtigung');
        }

        // Session freigeben, sonst serialisiert PHP die parallelen Abschnitts-Requests
        if (PHP_SESSION_ACTIVE === session_status()) {
            session_write_close();
        }

        $part = rex_request('part', 'string', 'summary');
        $siteId = rex_request('site', 'int', 0);
        $range = rex_request('range', 'string', 'last7');
        if (!in_array($range, self::RANGES, true)) {
            $range = 'last7';
        }

        try {
            $api = new MatomoApi((string) rex_config::get('matomo', 'matomo_url', ''), (string) rex_config::get('matomo', 'admin_token', ''));
            $sites = self::allowedSites($api);
            if ($siteId > 0) {
                $sites = array_values(array_filter($sites, static fn (array $s): bool => (int) $s['idsite'] === $siteId));
                if ([] === $sites) {
                    throw new Exception('Website nicht erlaubt');
                }
            }

            $payload = self::load($part, $range, $sites, rex_request('refresh', 'boolean', false));
        } catch (Exception $e) {
            $payload = ['success' => false, 'part' => $part, 'message' => $e->getMessage()];
        }

        rex_response::cleanOutputBuffers();
        rex_response::sendJson($payload);
        exit;
    }

    public function requiresCsrfProtection()
    {
        return false;
    }

    /**
     * Abschnitt laden, mit Datei-Cache (auch für Widgets nutzbar).
     *
     * @param list<array<string, mixed>> $sites erlaubte Websites
     * @return array{success: bool, part: string, data: array<string, mixed>, cached: bool, age: int}
     * @throws Exception
     */
    public static function load(string $part, string $range, array $sites, bool $refresh = false): array
    {
        if (!in_array($range, self::RANGES, true)) {
            $range = 'last7';
        }
        $cacheFile = self::cacheFile($part, $range, array_map(static fn (array $s): int => (int) $s['idsite'], $sites));
        $ttl = in_array($range, ['yesterday', 'lastmonth'], true) ? self::TTL_CLOSED : self::TTL_LIVE;
        $age = is_file($cacheFile) ? time() - (int) filemtime($cacheFile) : PHP_INT_MAX;
        $force = $refresh && $age > self::REFRESH_MIN_AGE;
        if (!$force && $age < $ttl) {
            $cached = json_decode((string) rex_file::get($cacheFile), true);
            if (is_array($cached) && isset($cached['data']) && is_array($cached['data'])) {
                return ['success' => true, 'part' => $part, 'data' => $cached['data'], 'cached' => true, 'age' => $age];
            }
        }

        $api = new MatomoApi((string) rex_config::get('matomo', 'matomo_url', ''), (string) rex_config::get('matomo', 'admin_token', ''));
        $data = match ($part) {
            'summary' => self::summary($api, $sites, $range),
            'chart' => self::chart($api, $sites, $range),
            'series' => self::series($api, $sites, $range),
            'pages' => self::pages($api, $sites, $range),
            'referrers' => self::referrers($api, $sites, $range),
            'devices' => self::simpleList($api, $sites, $range, 'DevicesDetection.getType', 8),
            'countries' => self::simpleList($api, $sites, $range, 'UserCountry.getCountry', 8, true),
            'times' => self::times($api, $sites, $range),
            'content' => self::content($api, $sites, $range),
            'search' => self::actionList($api, $sites, $range, 'Actions.getSiteSearchKeywords', 'nb_visits', 15),
            'downloads' => self::actionList($api, $sites, $range, 'Actions.getDownloads', 'nb_hits', 15),
            'outlinks' => self::actionList($api, $sites, $range, 'Actions.getOutlinks', 'nb_hits', 15),
            default => throw new Exception('Unbekannter Abschnitt'),
        };
        $payload = ['success' => true, 'part' => $part, 'data' => $data, 'cached' => false, 'age' => 0];
        rex_dir::create(dirname($cacheFile));
        rex_file::put($cacheFile, (string) json_encode($payload));
        return $payload;
    }

    /**
     * Tagesverlauf je Website (für Sparklines im Widget).
     *
     * @param list<array<string, mixed>> $sites
     * @return array<string, mixed>
     * @throws Exception
     */
    private static function series(MatomoApi $api, array $sites, string $range): array
    {
        $r = self::resolveRange($range)['series'];
        if ('hour' === $r['kind']) {
            $r = ['period' => 'day', 'date' => 'last7', 'kind' => 'day'];
        }
        $requests = [];
        foreach ($sites as $site) {
            $requests[] = ['method' => 'VisitsSummary.get', 'idSite' => (int) $site['idsite'], 'period' => $r['period'], 'date' => $r['date']];
        }
        $results = $api->bulk($requests);
        $out = [];
        foreach ($sites as $i => $site) {
            $result = $results[$i] ?? [];
            $rows = is_array($result) && isset($result['nb_visits']) ? [$r['date'] => $result] : (is_array($result) ? $result : []);
            ksort($rows);
            $values = [];
            foreach ($rows as $row) {
                $values[] = (int) (is_array($row) ? ($row['nb_visits'] ?? 0) : 0);
            }
            $out[(int) $site['idsite']] = $values;
        }
        return ['series' => $out];
    }

    /**
     * @param list<int> $siteIds
     */
    private static function cacheFile(string $part, string $range, array $siteIds): string
    {
        sort($siteIds);
        // Kennzahlen-Auswahl und Labels gehören zum Schlüssel: nach dem Speichern der Einstellungen gibt es frische Daten
        $config = in_array($part, ['summary', 'content'], true) ? json_encode([rex_config::get('matomo', Kpis::CONFIG_KEY, []), rex_config::get('matomo', ContentLabels::CONFIG_KEY, [])]) : '';
        return rex_path::addonCache('matomo', 'stats/' . $part . '-' . $range . '-' . md5(implode(',', $siteIds) . '|' . $config) . '.json');
    }

    /**
     * Websites, die der aktuelle Benutzer sehen darf: die ihm einzeln zugeordneten, sonst die dieser Installation (YRewrite + zusätzliche).
     *
     * @return list<array<string, mixed>>
     * @throws Exception
     */
    public static function allowedSites(MatomoApi $api): array
    {
        $sites = $api->getSites();
        // Einzeln zugeordnete Websites gelten auch ohne passende YRewrite-Domain, der Admin hat sie bewusst gewählt
        if (null !== UserAccess::allowedSiteIds()) {
            return array_values(UserAccess::filterSites($sites));
        }
        return self::visibleSites($sites);
    }

    /**
     * Websites dieser Installation: YRewrite-Domains plus die in der Konfiguration
     * zusätzlich freigeschalteten (z.B. extern betreute Websites im selben Matomo).
     *
     * @param array<int, array<string, mixed>> $sites alle Matomo-Sites
     * @return list<array<string, mixed>>
     */
    public static function visibleSites(array $sites): array
    {
        if (!YRewriteHelper::isAvailable()) {
            return array_values($sites);
        }
        $extra = array_map('intval', (array) rex_config::get('matomo', 'extra_site_ids', []));
        $visible = YRewriteHelper::filterMatomoSitesByYRewrite($sites);
        $ids = array_map(static fn (array $s): int => (int) $s['idsite'], $visible);
        foreach ($sites as $site) {
            if (in_array((int) $site['idsite'], $extra, true) && !in_array((int) $site['idsite'], $ids, true)) {
                $visible[] = $site;
            }
        }
        usort($visible, static fn (array $a, array $b): int => (int) $a['idsite'] <=> (int) $b['idsite']);
        return $visible;
    }

    /**
     * Matomo-Parameter (period/date) für den aktuellen und den vorherigen Zeitraum
     * sowie für den Verlauf.
     *
     * @return array{current: array{period: string, date: string}, previous: array{period: string, date: string}, series: array{period: string, date: string, kind: string}}
     */
    public static function resolveRange(string $range): array
    {
        $today = new DateTimeImmutable('today');
        $fmt = static fn (DateTimeImmutable $d): string => $d->format('Y-m-d');
        switch ($range) {
            case 'today':
                return [
                    'current' => ['period' => 'day', 'date' => 'today'],
                    'previous' => ['period' => 'day', 'date' => 'yesterday'],
                    'series' => ['period' => 'day', 'date' => 'today', 'kind' => 'hour'],
                ];
            case 'yesterday':
                $y = $today->sub(new DateInterval('P1D'));
                return [
                    'current' => ['period' => 'day', 'date' => 'yesterday'],
                    'previous' => ['period' => 'day', 'date' => $fmt($y->sub(new DateInterval('P1D')))],
                    'series' => ['period' => 'day', 'date' => 'yesterday', 'kind' => 'hour'],
                ];
            case 'week':
                // Kalenderperioden liefern eindeutige Besucher, freie Zeiträume nicht
                $start = $today->modify('monday this week');
                return [
                    'current' => ['period' => 'week', 'date' => 'today'],
                    'previous' => ['period' => 'week', 'date' => $fmt($start->sub(new DateInterval('P1D')))],
                    'series' => ['period' => 'day', 'date' => $fmt($start) . ',' . $fmt($today), 'kind' => 'day'],
                ];
            case 'month':
                $start = $today->modify('first day of this month');
                $prevStart = $start->modify('first day of previous month');
                return [
                    'current' => ['period' => 'month', 'date' => 'today'],
                    'previous' => ['period' => 'month', 'date' => $fmt($prevStart)],
                    'series' => ['period' => 'day', 'date' => $fmt($start) . ',' . $fmt($today), 'kind' => 'day'],
                ];
            case 'lastmonth':
                // abgeschlossener Vormonat (typisch für Monatsberichte)
                $start = $today->modify('first day of previous month');
                $end = $today->modify('last day of previous month');
                return [
                    'current' => ['period' => 'month', 'date' => $fmt($start)],
                    'previous' => ['period' => 'month', 'date' => $fmt($start->modify('first day of previous month'))],
                    'series' => ['period' => 'day', 'date' => $fmt($start) . ',' . $fmt($end), 'kind' => 'day'],
                ];
            case 'year':
                $start = $today->modify('first day of january this year');
                return [
                    'current' => ['period' => 'year', 'date' => 'today'],
                    'previous' => ['period' => 'year', 'date' => $fmt($start->modify('-1 year'))],
                    'series' => ['period' => 'month', 'date' => $fmt($start) . ',' . $fmt($today), 'kind' => 'month'],
                ];
            case 'last90':
            case 'last30':
            case 'last7':
            default:
                $days = 'last90' === $range ? 90 : ('last30' === $range ? 30 : 7);
                $start = $today->sub(new DateInterval('P' . ($days - 1) . 'D'));
                $prevEnd = $start->sub(new DateInterval('P1D'));
                $prevStart = $prevEnd->sub(new DateInterval('P' . ($days - 1) . 'D'));
                return [
                    'current' => ['period' => 'range', 'date' => $fmt($start) . ',' . $fmt($today)],
                    'previous' => ['period' => 'range', 'date' => $fmt($prevStart) . ',' . $fmt($prevEnd)],
                    'series' => ['period' => 'day', 'date' => $fmt($start) . ',' . $fmt($today), 'kind' => 'day'],
                ];
        }
    }

    /**
     * @param list<array<string, mixed>> $sites
     * @return array<string, mixed>
     * @throws Exception
     */
    private static function summary(MatomoApi $api, array $sites, string $range): array
    {
        $r = self::resolveRange($range);
        $requests = [];
        foreach ($sites as $site) {
            $id = (int) $site['idsite'];
            $requests[] = ['method' => 'VisitsSummary.get', 'idSite' => $id] + $r['current'];
            $requests[] = ['method' => 'VisitsSummary.get', 'idSite' => $id] + $r['previous'];
        }
        $results = $api->bulk($requests);

        $current = self::emptyMetrics();
        $previous = self::emptyMetrics();
        $perSite = [];
        foreach ($sites as $i => $site) {
            $cur = self::metrics($results[$i * 2] ?? []);
            $prev = self::metrics($results[$i * 2 + 1] ?? []);
            $current = self::addMetrics($current, $cur);
            $previous = self::addMetrics($previous, $prev);
            $perSite[] = [
                'idsite' => (int) $site['idsite'],
                'name' => (string) $site['name'],
                'host' => (string) parse_url((string) ($site['main_url'] ?? ''), PHP_URL_HOST),
                'open_url' => UserAccess::openUrl((int) $site['idsite']),
                'metrics' => self::finish($cur),
                'previous' => self::finish($prev),
            ];
        }

        // Matomo liefert eindeutige Besucher nur für Kalenderperioden (Tag, Woche, Monat; Jahr/Zeitraum je nach Konfiguration)
        $hasUnique = false;
        foreach ($results as $i => $result) {
            if (0 === $i % 2 && is_array($result) && isset($result['nb_uniq_visitors'])) {
                $hasUnique = true;
            }
        }

        // Kacheln: gewählte Kennzahlen (je Website einstellbar), Zusatzquellen nur bei Bedarf
        $keys = Kpis::forSites(array_map(static fn (array $s): int => (int) $s['idsite'], $sites));
        $sources = Kpis::sources($keys);
        $rawCur = [];
        $rawPrev = [];
        if ([] !== $sources) {
            $extra = [];
            foreach ($sites as $site) {
                foreach ($sources as $source) {
                    $extra[] = [$source, 'cur', Kpis::request($source, (int) $site['idsite'], $r['current'])];
                    $extra[] = [$source, 'prev', Kpis::request($source, (int) $site['idsite'], $r['previous'])];
                }
            }
            foreach ($api->bulk(array_column($extra, 2)) as $i => $result) {
                [$source, $which] = $extra[$i];
                foreach (Kpis::raw($source, $result) as $k => $v) {
                    if ('cur' === $which) {
                        $rawCur[$k] = ($rawCur[$k] ?? 0) + $v;
                    } else {
                        $rawPrev[$k] = ($rawPrev[$k] ?? 0) + $v;
                    }
                }
            }
        }
        $finishedCur = self::finish($current);
        $finishedPrev = self::finish($previous);
        $tiles = [];
        $valuesCur = Kpis::values($keys, $finishedCur, $rawCur);
        $valuesPrev = Kpis::values($keys, $finishedPrev, $rawPrev);
        foreach ($keys as $key) {
            $tiles[] = ['key' => $key, 'value' => $valuesCur[$key], 'previous' => $valuesPrev[$key], 'format' => Kpis::CATALOG[$key][1], 'invert' => Kpis::CATALOG[$key][2]];
        }

        return [
            'current' => $finishedCur,
            'previous' => $finishedPrev,
            'tiles' => $tiles,
            'sites' => $perSite,
            'range' => $r['current'],
            'has_unique' => $hasUnique,
        ];
    }

    /**
     * @param list<array<string, mixed>> $sites
     * @return array<string, mixed>
     * @throws Exception
     */
    private static function chart(MatomoApi $api, array $sites, string $range): array
    {
        $r = self::resolveRange($range)['series'];
        $requests = [];
        foreach ($sites as $site) {
            $requests[] = 'hour' === $r['kind']
                ? ['method' => 'VisitTime.getVisitInformationPerServerTime', 'idSite' => (int) $site['idsite'], 'period' => $r['period'], 'date' => $r['date']]
                : ['method' => 'VisitsSummary.get', 'idSite' => (int) $site['idsite'], 'period' => $r['period'], 'date' => $r['date']];
        }
        $results = $api->bulk($requests);

        $visits = [];
        $actions = [];
        foreach ($results as $result) {
            if (!is_array($result)) {
                continue;
            }
            if ('hour' === $r['kind']) {
                foreach ($result as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $label = (string) ($row['label'] ?? '');
                    $visits[$label] = ($visits[$label] ?? 0) + (int) ($row['nb_visits'] ?? 0);
                    $actions[$label] = ($actions[$label] ?? 0) + (int) ($row['nb_actions'] ?? 0);
                }
            } else {
                // Einzelner Tag liefert flache Metriken, ein Zeitraum ein Datum => Metriken
                $rows = isset($result['nb_visits']) ? [$r['date'] => $result] : $result;
                foreach ($rows as $date => $row) {
                    $visits[(string) $date] = ($visits[(string) $date] ?? 0) + (int) (is_array($row) ? ($row['nb_visits'] ?? 0) : 0);
                    $actions[(string) $date] = ($actions[(string) $date] ?? 0) + (int) (is_array($row) ? ($row['nb_actions'] ?? 0) : 0);
                }
            }
        }
        ksort($visits);
        ksort($actions);

        return [
            'kind' => $r['kind'],
            'labels' => array_keys($visits),
            'visits' => array_values($visits),
            'actions' => array_values($actions),
        ];
    }

    /**
     * Besuche nach Tageszeit (24 Stunden, Serverzeit) und Wochentag.
     *
     * @param list<array<string, mixed>> $sites
     * @return array<string, mixed>
     * @throws Exception
     */
    private static function times(MatomoApi $api, array $sites, string $range): array
    {
        $r = self::resolveRange($range)['current'];
        $requests = [];
        foreach ($sites as $site) {
            $requests[] = ['method' => 'VisitTime.getVisitInformationPerServerTime', 'idSite' => (int) $site['idsite']] + $r;
            $requests[] = ['method' => 'VisitTime.getByDayOfWeek', 'idSite' => (int) $site['idsite']] + $r;
        }
        $results = $api->bulk($requests);
        $hours = array_fill(0, 24, 0);
        $weekdays = array_fill(1, 7, 0);
        foreach ($sites as $i => $site) {
            foreach (is_array($results[$i * 2] ?? null) ? $results[$i * 2] : [] as $row) {
                if (is_array($row) && isset($row['label'])) {
                    $h = (int) $row['label'];
                    if ($h >= 0 && $h < 24) {
                        $hours[$h] += (int) ($row['nb_visits'] ?? 0);
                    }
                }
            }
            foreach (is_array($results[$i * 2 + 1] ?? null) ? $results[$i * 2 + 1] : [] as $row) {
                if (is_array($row) && isset($row['day_of_week'])) {
                    $d = (int) $row['day_of_week'];
                    if ($d >= 1 && $d <= 7) {
                        $weekdays[$d] += (int) ($row['nb_visits'] ?? 0);
                    }
                }
            }
        }
        return ['hours' => $hours, 'weekdays' => array_values($weekdays)];
    }

    /**
     * @param list<array<string, mixed>> $sites
     * @return array<string, mixed>
     * @throws Exception
     */
    private static function pages(MatomoApi $api, array $sites, string $range): array
    {
        $r = self::resolveRange($range)['current'];
        $requests = [];
        foreach ($sites as $site) {
            $requests[] = ['method' => 'Actions.getPageUrls', 'idSite' => (int) $site['idsite'], 'flat' => 1, 'filter_limit' => 15, 'filter_sort_column' => 'nb_hits'] + $r;
        }
        $merged = [];
        foreach ($api->bulk($requests) as $i => $result) {
            foreach (is_array($result) ? $result : [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $key = (string) ($row['url'] ?? $row['label'] ?? '');
                if ('' === $key) {
                    continue;
                }
                $entry = $merged[$key] ?? ['label' => (string) ($row['label'] ?? $key), 'url' => (string) ($row['url'] ?? ''), 'host' => (string) parse_url((string) ($sites[$i]['main_url'] ?? ''), PHP_URL_HOST), 'hits' => 0, 'visits' => 0, 'time' => 0];
                $entry['hits'] += (int) ($row['nb_hits'] ?? 0);
                $entry['visits'] += (int) ($row['nb_visits'] ?? 0);
                $entry['time'] += (int) ($row['sum_time_spent'] ?? 0);
                $merged[$key] = $entry;
            }
        }
        usort($merged, static fn (array $a, array $b): int => $b['hits'] <=> $a['hits']);
        $rows = [];
        foreach (array_slice($merged, 0, 10) as $entry) {
            $entry['avg_time'] = $entry['hits'] > 0 ? (int) round($entry['time'] / $entry['hits']) : 0;
            $entry['title'] = self::articleTitle($entry['url']);
            unset($entry['time']);
            $rows[] = $entry;
        }
        return ['rows' => $rows];
    }

    /**
     * Inhalte mit Label (News, Veranstaltung, Seite …): alle aufgerufenen Seiten, je Inhalt zusammengefasst.
     * Grundlage für den Inhalts-Browser und den PDF-Bericht.
     *
     * @param list<array<string, mixed>> $sites
     * @return array<string, mixed>
     * @throws Exception
     */
    private static function content(MatomoApi $api, array $sites, string $range): array
    {
        $r = self::resolveRange($range)['current'];
        $requests = [];
        foreach ($sites as $site) {
            $requests[] = ['method' => 'Actions.getPageUrls', 'idSite' => (int) $site['idsite'], 'flat' => 1, 'filter_limit' => self::CONTENT_LIMIT, 'filter_sort_column' => 'nb_hits'] + $r;
        }
        $merged = [];
        foreach ($api->bulk($requests) as $i => $result) {
            $host = (string) parse_url((string) ($sites[$i]['main_url'] ?? ''), PHP_URL_HOST);
            $rows = [];
            foreach (is_array($result) ? $result : [] as $row) {
                if (is_array($row) && '' !== (string) ($row['url'] ?? '')) {
                    $rows[] = $row;
                }
            }
            $resolved = ContentLabels::resolve(array_values(array_unique(array_map(static fn (array $row): string => (string) $row['url'], $rows))), $host);
            foreach ($rows as $row) {
                $url = (string) $row['url'];
                $info = $resolved[$url] ?? ['key' => 'path:' . $url, 'label' => '', 'title' => '', 'edit' => ''];
                $key = (int) $sites[$i]['idsite'] . '|' . $info['key'];
                $entry = $merged[$key] ?? ['title' => $info['title'], 'label' => $info['label'], 'url' => $url, 'path' => self::pathOf($url), 'host' => $host, 'edit' => $info['edit'], 'hits' => 0, 'visits' => 0, 'time' => 0, 'urls' => 0, 'top' => 0];
                $hits = (int) ($row['nb_hits'] ?? 0);
                // die meistgenutzte Adresse gilt als Adresse des Inhalts
                if ($hits > $entry['top']) {
                    $entry['url'] = $url;
                    $entry['path'] = self::pathOf($url);
                    $entry['top'] = $hits;
                }
                $entry['hits'] += $hits;
                $entry['visits'] += (int) ($row['nb_visits'] ?? 0);
                $entry['time'] += (int) ($row['sum_time_spent'] ?? 0);
                ++$entry['urls'];
                $merged[$key] = $entry;
            }
        }
        usort($merged, static fn (array $a, array $b): int => $b['hits'] <=> $a['hits']);
        $rows = [];
        $labels = [];
        foreach ($merged as $entry) {
            $entry['avg_time'] = $entry['hits'] > 0 ? (int) round($entry['time'] / $entry['hits']) : 0;
            unset($entry['time'], $entry['top']);
            $rows[] = $entry;
            $labels[$entry['label']] = ($labels[$entry['label']] ?? 0) + $entry['hits'];
        }
        arsort($labels);
        $labelRows = [];
        foreach ($labels as $label => $hits) {
            $labelRows[] = ['label' => (string) $label, 'hits' => $hits];
        }
        return ['rows' => $rows, 'labels' => $labelRows, 'limit' => self::CONTENT_LIMIT];
    }

    /** Pfad mit Query (alte Adressen wie ?news=123 bleiben unterscheidbar) */
    private static function pathOf(string $url): string
    {
        $query = (string) parse_url($url, PHP_URL_QUERY);
        return (string) parse_url($url, PHP_URL_PATH) . ('' !== $query ? '?' . $query : '');
    }

    /**
     * Liste aus der Actions-API (Website-Suche, Downloads, ausgehende Links), über alle Websites zusammengefasst.
     *
     * @param list<array<string, mixed>> $sites
     * @return array<string, mixed>
     * @throws Exception
     */
    private static function actionList(MatomoApi $api, array $sites, string $range, string $method, string $metric, int $limit): array
    {
        $r = self::resolveRange($range)['current'];
        $requests = [];
        foreach ($sites as $site) {
            $requests[] = ['method' => $method, 'idSite' => (int) $site['idsite'], 'flat' => 1, 'filter_limit' => 50, 'filter_sort_column' => $metric] + $r;
        }
        $values = [];
        foreach ($api->bulk($requests) as $result) {
            foreach (is_array($result) ? $result : [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $label = (string) ($row['url'] ?? $row['label'] ?? '');
                if ('' === $label) {
                    continue;
                }
                $values[$label] = ($values[$label] ?? 0) + (int) ($row[$metric] ?? 0);
            }
        }
        arsort($values);
        $rows = [];
        foreach (array_slice($values, 0, $limit, true) as $label => $value) {
            if ($value > 0) {
                $rows[] = ['label' => (string) $label, 'value' => $value];
            }
        }
        return ['rows' => $rows];
    }

    /**
     * Name des REDAXO-Artikels zu einer getrackten URL (über YRewrite), damit Redakteure
     * nicht nur "/" sehen. Leer, wenn nicht auflösbar.
     */
    public static function articleTitle(string $url): string
    {
        if ('' === $url || !YRewriteHelper::isAvailable() || !class_exists(\rex_yrewrite::class)) {
            return '';
        }
        $host = YRewriteHelper::normalizeHost((string) parse_url($url, PHP_URL_HOST));
        $path = ltrim(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '/');
        try {
            foreach (\rex_yrewrite::getDomains() as $domain) {
                if ('default' === $domain->getName() || YRewriteHelper::normalizeHost($domain->getHost()) !== $host) {
                    continue;
                }
                $articleId = 0;
                $clangId = $domain->getStartClang();
                if ('' === $path) {
                    $articleId = $domain->getStartId();
                } else {
                    foreach (array_unique([$path, rtrim($path, '/') . '/', rtrim($path, '/')]) as $candidate) {
                        $found = \rex_yrewrite::getArticleIdByUrl($domain, $candidate);
                        if (is_array($found) && [] !== $found) {
                            $articleId = (int) array_key_first($found);
                            $clangId = (int) $found[$articleId];
                            break;
                        }
                    }
                }
                if ($articleId > 0) {
                    $article = \rex_article::get($articleId, $clangId);
                    return null !== $article ? $article->getName() : '';
                }
                return '';
            }
        } catch (\Throwable) {
            // YRewrite-Pfade nicht verfügbar: nur der Pfad wird angezeigt
        }
        return '';
    }

    /**
     * @param list<array<string, mixed>> $sites
     * @return array<string, mixed>
     * @throws Exception
     */
    private static function referrers(MatomoApi $api, array $sites, string $range): array
    {
        $r = self::resolveRange($range)['current'];
        $requests = [];
        foreach ($sites as $site) {
            $requests[] = ['method' => 'Referrers.getReferrerType', 'idSite' => (int) $site['idsite']] + $r;
            $requests[] = ['method' => 'Referrers.getWebsites', 'idSite' => (int) $site['idsite'], 'filter_limit' => 10, 'filter_sort_column' => 'nb_visits'] + $r;
        }
        $results = $api->bulk($requests);
        $types = [];
        $websites = [];
        foreach ($sites as $i => $site) {
            foreach (is_array($results[$i * 2] ?? null) ? $results[$i * 2] : [] as $row) {
                if (is_array($row)) {
                    $label = (string) ($row['label'] ?? '');
                    $types[$label] = ($types[$label] ?? 0) + (int) ($row['nb_visits'] ?? 0);
                }
            }
            foreach (is_array($results[$i * 2 + 1] ?? null) ? $results[$i * 2 + 1] : [] as $row) {
                if (is_array($row)) {
                    $label = (string) ($row['label'] ?? '');
                    $websites[$label] = ($websites[$label] ?? 0) + (int) ($row['nb_visits'] ?? 0);
                }
            }
        }
        arsort($types);
        arsort($websites);
        return [
            'types' => self::toRows($types),
            'websites' => array_slice(self::toRows($websites), 0, 6),
        ];
    }

    /**
     * @param list<array<string, mixed>> $sites
     * @return array<string, mixed>
     * @throws Exception
     */
    private static function simpleList(MatomoApi $api, array $sites, string $range, string $method, int $limit, bool $withCode = false): array
    {
        $r = self::resolveRange($range)['current'];
        $requests = [];
        foreach ($sites as $site) {
            $requests[] = ['method' => $method, 'idSite' => (int) $site['idsite'], 'filter_limit' => 12] + $r;
        }
        $values = [];
        $codes = [];
        foreach ($api->bulk($requests) as $result) {
            foreach (is_array($result) ? $result : [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $label = (string) ($row['label'] ?? '');
                $values[$label] = ($values[$label] ?? 0) + (int) ($row['nb_visits'] ?? 0);
                if ($withCode && isset($row['code'])) {
                    $codes[$label] = (string) $row['code'];
                }
            }
        }
        arsort($values);
        $rows = array_slice(self::toRows($values), 0, $limit);
        if ($withCode) {
            foreach ($rows as &$row) {
                $row['code'] = $codes[$row['label']] ?? '';
            }
            unset($row);
        }
        return ['rows' => $rows];
    }

    /**
     * @param array<string, int> $values
     * @return list<array{label: string, visits: int}>
     */
    private static function toRows(array $values): array
    {
        $rows = [];
        foreach ($values as $label => $visits) {
            if ($visits > 0) {
                $rows[] = ['label' => (string) $label, 'visits' => $visits];
            }
        }
        return $rows;
    }

    /** @return array<string, int|float> */
    private static function emptyMetrics(): array
    {
        return ['visits' => 0, 'unique' => 0, 'actions' => 0, 'bounce_count' => 0, 'visit_length' => 0, 'converted' => 0, 'max_actions' => 0];
    }

    /**
     * @param mixed $row
     * @return array<string, int|float>
     */
    private static function metrics($row): array
    {
        $m = self::emptyMetrics();
        if (!is_array($row) || !isset($row['nb_visits'])) {
            return $m;
        }
        $m['visits'] = (int) $row['nb_visits'];
        $m['unique'] = (int) ($row['nb_uniq_visitors'] ?? 0);
        $m['actions'] = (int) ($row['nb_actions'] ?? 0);
        $m['bounce_count'] = (int) ($row['bounce_count'] ?? 0);
        $m['visit_length'] = (int) ($row['sum_visit_length'] ?? 0);
        $m['converted'] = (int) ($row['nb_visits_converted'] ?? 0);
        $m['max_actions'] = (int) ($row['max_actions'] ?? 0);
        return $m;
    }

    /**
     * @param array<string, int|float> $a
     * @param array<string, int|float> $b
     * @return array<string, int|float>
     */
    private static function addMetrics(array $a, array $b): array
    {
        foreach ($b as $key => $value) {
            $a[$key] = 'max_actions' === $key ? max($a[$key] ?? 0, $value) : ($a[$key] ?? 0) + $value;
        }
        return $a;
    }

    /**
     * Abgeleitete Kennzahlen (Absprungrate, Ø Dauer, Aktionen/Besuch).
     *
     * @param array<string, int|float> $m
     * @return array<string, int|float>
     */
    private static function finish(array $m): array
    {
        $visits = (int) ($m['visits'] ?? 0);
        $m['bounce_rate'] = $visits > 0 ? round(((int) $m['bounce_count'] / $visits) * 100, 1) : 0;
        $m['avg_time'] = $visits > 0 ? (int) round((int) $m['visit_length'] / $visits) : 0;
        $m['actions_per_visit'] = $visits > 0 ? round((int) $m['actions'] / $visits, 1) : 0;
        $m['conversion_rate'] = $visits > 0 ? round(((int) ($m['converted'] ?? 0) / $visits) * 100, 1) : 0;
        return $m;
    }
}
