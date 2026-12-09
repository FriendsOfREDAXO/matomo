<?php

namespace FriendsOfRedaxo\Matomo;

use rex;
use rex_addon;
use rex_article;
use rex_config;
use rex_sql;
use rex_url;
use rex_yrewrite;
use Throwable;

/**
 * Ordnet getrackte Seiten-URLs ihren Inhalten in REDAXO zu und vergibt ein Label
 * („News“, „Veranstaltung“, „Veranstaltungsbericht“, „Seite“ …), ganz ohne Änderung am Tracking.
 *
 * Reihenfolge je URL:
 *  1. url-AddOn: Eintrag zur URL (Profil + Datensatz) → Label des Profils, ggf. überschrieben durch eine Regel
 *     auf ein Feld des Datensatzes (z. B. news_type enthält 6 oder 21 → „Veranstaltungsbericht“).
 *     Alte Adressen in der Form „<Profil-Seite>?param=<ID>“ werden demselben Datensatz zugeordnet.
 *  2. URL-Muster (Pfad beginnt mit / enthält …) → Label
 *  3. REDAXO-Artikel über YRewrite → Label für Artikel („Seite“)
 *
 * Gleiche Inhalte unter verschiedenen Adressen bekommen denselben Schlüssel und werden zusammengezählt.
 *
 * Konfiguration (rex_config matomo/content_labels):
 *  profiles: [namespace => label], rules: [[profile, field, values, label]], patterns: [[pattern, label]], article_label: string
 */
final class ContentLabels
{
    public const CONFIG_KEY = 'content_labels';

    /** @var array<int, array{id: int, namespace: string, article_id: int, clang_id: int, table: string, title_column: string, base_path: string, host: string}>|null */
    private static ?array $profiles = null;

    /** @return array{profiles: array<string, string>, rules: list<array{profile: string, field: string, values: string, label: string}>, patterns: list<array{pattern: string, label: string}>, article_label: string} */
    public static function config(): array
    {
        $c = rex_config::get('matomo', self::CONFIG_KEY, []);
        $c = is_array($c) ? $c : [];
        $profiles = [];
        foreach ((array) ($c['profiles'] ?? []) as $ns => $label) {
            if ('' !== trim((string) $label)) {
                $profiles[(string) $ns] = trim((string) $label);
            }
        }
        $rules = [];
        foreach ((array) ($c['rules'] ?? []) as $r) {
            $r = is_array($r) ? $r : [];
            $rule = ['profile' => trim((string) ($r['profile'] ?? '')), 'field' => trim((string) ($r['field'] ?? '')), 'values' => trim((string) ($r['values'] ?? '')), 'label' => trim((string) ($r['label'] ?? ''))];
            if ('' !== $rule['profile'] && '' !== $rule['field'] && '' !== $rule['values'] && '' !== $rule['label']) {
                $rules[] = $rule;
            }
        }
        $patterns = [];
        foreach ((array) ($c['patterns'] ?? []) as $p) {
            $p = is_array($p) ? $p : [];
            $pattern = ['pattern' => trim((string) ($p['pattern'] ?? '')), 'label' => trim((string) ($p['label'] ?? ''))];
            if ('' !== $pattern['pattern'] && '' !== $pattern['label']) {
                $patterns[] = $pattern;
            }
        }
        return [
            'profiles' => $profiles,
            'rules' => $rules,
            'patterns' => $patterns,
            'article_label' => trim((string) ($c['article_label'] ?? '')),
        ];
    }

    /** @param array<string, mixed> $config */
    public static function save(array $config): void
    {
        rex_config::set('matomo', self::CONFIG_KEY, $config);
    }

    public static function urlAddonAvailable(): bool
    {
        return rex_addon::exists('url') && rex_addon::get('url')->isAvailable();
    }

    /**
     * Profile des url-AddOns mit Tabelle, Titelspalte und Basis-Pfad (Adresse der Profilseite).
     *
     * @return array<int, array{id: int, namespace: string, article_id: int, clang_id: int, table: string, title_column: string, base_path: string, host: string}>
     */
    public static function profiles(): array
    {
        if (null !== self::$profiles) {
            return self::$profiles;
        }
        self::$profiles = [];
        if (!self::urlAddonAvailable()) {
            return self::$profiles;
        }
        try {
            $rows = rex_sql::factory()->getArray('SELECT id, namespace, article_id, clang_id, table_name, table_parameters FROM ' . rex::getTable('url_generator_profile') . ' ORDER BY id');
        } catch (Throwable) {
            return self::$profiles;
        }
        foreach ($rows as $row) {
            $params = json_decode((string) $row['table_parameters'], true);
            $params = is_array($params) ? $params : [];
            // table_name hat die Form "<DB-Nr>_xxx_<Tabelle>"
            $table = (string) preg_replace('/^\d+_xxx_/', '', (string) $row['table_name']);
            $basePath = '';
            $host = '';
            $article = rex_article::get((int) $row['article_id'], max(1, (int) $row['clang_id']));
            if (null !== $article) {
                $url = $article->getUrl();
                $basePath = (string) parse_url($url, PHP_URL_PATH);
                $host = YRewriteHelper::normalizeHost((string) parse_url($url, PHP_URL_HOST));
                if ('' === $host && YRewriteHelper::isAvailable()) {
                    $domain = rex_yrewrite::getDomainByArticleId((int) $row['article_id']);
                    $host = null !== $domain ? YRewriteHelper::normalizeHost($domain->getHost()) : '';
                }
            }
            self::$profiles[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'namespace' => (string) $row['namespace'],
                'article_id' => (int) $row['article_id'],
                'clang_id' => max(1, (int) $row['clang_id']),
                'table' => $table,
                'title_column' => (string) ($params['column_seo_title'] ?? ''),
                'base_path' => '/' . trim($basePath, '/') . ('' !== trim($basePath, '/') ? '/' : ''),
                'host' => $host,
            ];
        }
        return self::$profiles;
    }

    /**
     * Ordnet viele URLs auf einmal zu (wenige Datenbankabfragen).
     *
     * @param list<string> $urls vollständige URLs aus Matomo (mit oder ohne Schema)
     * @param string $siteHost Host der Matomo-Website (für die Zuordnung zur YRewrite-Domain)
     * @return array<string, array{key: string, label: string, title: string, edit: string}> je Eingabe-URL
     */
    public static function resolve(array $urls, string $siteHost = ''): array
    {
        $config = self::config();
        $out = [];
        $siteHost = YRewriteHelper::normalizeHost($siteHost);
        $knownHosts = YRewriteHelper::isAvailable() ? array_map([YRewriteHelper::class, 'normalizeHost'], array_column(YRewriteHelper::getAvailableDomains(), 'host')) : [];
        // Gehört die Matomo-Website zu keiner YRewrite-Domain (z. B. Entwicklungskopie mit anderem Host),
        // wird nur über den Pfad zugeordnet, und nur, wenn der Pfad eindeutig ist.
        $hostKnown = '' !== $siteHost && in_array($siteHost, $knownHosts, true);

        // 1. url-AddOn: Einträge zu allen Pfaden in einer Abfrage
        $parsed = [];
        foreach ($urls as $url) {
            $u = (string) $url;
            $parts = parse_url(str_starts_with($u, 'http') || str_starts_with($u, '//') ? $u : 'https://' . ltrim($u, '/'));
            $host = YRewriteHelper::normalizeHost((string) ($parts['host'] ?? $siteHost));
            $path = '/' . ltrim(rawurldecode((string) ($parts['path'] ?? '/')), '/');
            $parsed[$u] = ['host' => '' !== $host ? $host : $siteHost, 'path' => $path, 'query' => (string) ($parts['query'] ?? '')];
        }

        $entries = self::urlEntries($parsed, $hostKnown);
        $records = self::records($entries, $config);

        foreach ($parsed as $url => $p) {
            $entry = $entries[$url] ?? null;
            if (null !== $entry) {
                $profile = self::profiles()[$entry['profile_id']] ?? null;
                $record = $records[$entry['profile_id']][$entry['data_id']] ?? [];
                $label = null !== $profile ? ($config['profiles'][$profile['namespace']] ?? '') : '';
                foreach ($config['rules'] as $rule) {
                    if (null !== $profile && $rule['profile'] === $profile['namespace'] && isset($record[$rule['field']]) && self::matches((string) $record[$rule['field']], $rule['values'])) {
                        $label = $rule['label'];
                        break;
                    }
                }
                $title = trim((string) ($record['__title'] ?? $entry['title']));
                $out[$url] = [
                    'key' => 'url:' . $entry['profile_id'] . ':' . $entry['data_id'],
                    'label' => $label,
                    'title' => $title,
                    'edit' => null !== $profile && '' !== $profile['table'] ? self::yformEditUrl($profile['table'], $entry['data_id']) : '',
                ];
                continue;
            }

            // 2. URL-Muster
            $label = '';
            foreach ($config['patterns'] as $pattern) {
                if (self::patternMatches($p['path'] . ('' !== $p['query'] ? '?' . $p['query'] : ''), $pattern['pattern'])) {
                    $label = $pattern['label'];
                    break;
                }
            }

            // 3. REDAXO-Artikel
            $article = self::article($p['host'], $p['path'], $hostKnown);
            if (null !== $article) {
                $out[$url] = [
                    'key' => 'art:' . $article->getId() . ':' . $article->getClangId(),
                    'label' => '' !== $label ? $label : $config['article_label'],
                    'title' => $article->getName(),
                    'edit' => rex_url::backendPage('content/edit', ['article_id' => $article->getId(), 'clang' => $article->getClangId(), 'mode' => 'edit'], false),
                ];
                continue;
            }
            $out[$url] = ['key' => 'path:' . $p['host'] . $p['path'], 'label' => $label, 'title' => '', 'edit' => ''];
        }
        return $out;
    }

    /** Enthält ein (ggf. mehrwertiges) Feld einen der Werte? Trennzeichen im Feld: Komma, Pipe, Semikolon. */
    public static function matches(string $fieldValue, string $values): bool
    {
        $have = array_filter(array_map('trim', preg_split('/[,|;]/', $fieldValue) ?: []), static fn (string $v): bool => '' !== $v);
        $want = array_filter(array_map('trim', explode(',', $values)), static fn (string $v): bool => '' !== $v);
        return [] !== array_intersect($have, $want);
    }

    /** Muster: „/pfad/“ = Pfad beginnt damit, „*teil*“ = enthält, „~regex~“ = regulärer Ausdruck */
    public static function patternMatches(string $path, string $pattern): bool
    {
        if (strlen($pattern) > 2 && '~' === $pattern[0] && '~' === substr($pattern, -1)) {
            return 1 === @preg_match($pattern . 'u', $path);
        }
        if (str_starts_with($pattern, '*') && str_ends_with($pattern, '*') && strlen($pattern) > 2) {
            return str_contains($path, substr($pattern, 1, -1));
        }
        return str_starts_with($path, $pattern);
    }

    /**
     * @param array<string, array{host: string, path: string, query: string}> $parsed
     * @return array<string, array{profile_id: int, data_id: int, title: string}>
     */
    private static function urlEntries(array $parsed, bool $hostKnown): array
    {
        if (!self::urlAddonAvailable() || [] === $parsed) {
            return [];
        }
        $paths = [];
        foreach ($parsed as $p) {
            $paths[$p['path']] = true;
            $paths[rtrim($p['path'], '/') . '/'] = true;
        }
        $byPath = [];
        try {
            foreach (array_chunk(array_keys($paths), 400) as $chunk) {
                $where = [];
                $params = [];
                foreach ($chunk as $path) {
                    $where[] = 'url LIKE ?';
                    $params[] = '%' . self::likeEscape($path);
                }
                $sql = rex_sql::factory();
                $rows = $sql->getArray('SELECT profile_id, data_id, url, seo FROM ' . rex::getTable('url_generator_url') . ' WHERE ' . implode(' OR ', $where), $params);
                foreach ($rows as $row) {
                    $u = (string) $row['url'];
                    $host = YRewriteHelper::normalizeHost((string) parse_url(str_starts_with($u, '//') ? 'https:' . $u : $u, PHP_URL_HOST));
                    $path = '/' . ltrim((string) parse_url(str_starts_with($u, '//') ? 'https:' . $u : $u, PHP_URL_PATH), '/');
                    $seo = json_decode((string) $row['seo'], true);
                    $byPath[$path][] = ['host' => $host, 'profile_id' => (int) $row['profile_id'], 'data_id' => (int) $row['data_id'], 'title' => is_array($seo) ? (string) ($seo['title'] ?? '') : ''];
                }
            }
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($parsed as $url => $p) {
            $candidates = $byPath[$p['path']] ?? $byPath[rtrim($p['path'], '/') . '/'] ?? [];
            $pick = self::pick($candidates, $p['host'], $hostKnown);
            if (null === $pick && '' !== $p['query']) {
                // alte Adresse: Profilseite mit Datensatz-ID als Parameter, z. B. /aktuelles/nachricht/?news=2084
                parse_str($p['query'], $q);
                $ids = array_values(array_filter($q, static fn ($v): bool => is_string($v) && ctype_digit($v)));
                if (1 === count($ids)) {
                    foreach (self::profiles() as $profile) {
                        if ($profile['base_path'] === rtrim($p['path'], '/') . '/' && (!$hostKnown || $profile['host'] === $p['host'] || '' === $profile['host'])) {
                            $pick = ['host' => $p['host'], 'profile_id' => $profile['id'], 'data_id' => (int) $ids[0], 'title' => ''];
                            break;
                        }
                    }
                }
            }
            if (null !== $pick) {
                $out[$url] = ['profile_id' => $pick['profile_id'], 'data_id' => $pick['data_id'], 'title' => $pick['title']];
            }
        }
        return $out;
    }

    /**
     * @param list<array{host: string, profile_id: int, data_id: int, title: string}> $candidates
     * @return array{host: string, profile_id: int, data_id: int, title: string}|null
     */
    private static function pick(array $candidates, string $host, bool $hostKnown): ?array
    {
        if ([] === $candidates) {
            return null;
        }
        if ($hostKnown) {
            foreach ($candidates as $c) {
                if ($c['host'] === $host) {
                    return $c;
                }
            }
            return null;
        }
        // Host unbekannt: nur eindeutige Pfade zuordnen
        $distinct = [];
        foreach ($candidates as $c) {
            $distinct[$c['profile_id'] . ':' . $c['data_id']] = $c;
        }
        return 1 === count($distinct) ? reset($distinct) : null;
    }

    /**
     * Datensätze für Regeln und Titel laden (eine Abfrage je Profil).
     *
     * @param array<string, array{profile_id: int, data_id: int, title: string}> $entries
     * @param array{profiles: array<string, string>, rules: list<array{profile: string, field: string, values: string, label: string}>, patterns: list<array{pattern: string, label: string}>, article_label: string} $config
     * @return array<int, array<int, array<string, string>>>
     */
    private static function records(array $entries, array $config): array
    {
        $ids = [];
        foreach ($entries as $e) {
            $ids[$e['profile_id']][$e['data_id']] = true;
        }
        $out = [];
        foreach ($ids as $profileId => $dataIds) {
            $profile = self::profiles()[$profileId] ?? null;
            if (null === $profile || '' === $profile['table']) {
                continue;
            }
            try {
                $columns = array_column(rex_sql::showColumns($profile['table']), 'name');
            } catch (Throwable) {
                continue;
            }
            $fields = [];
            foreach ($config['rules'] as $rule) {
                if ($rule['profile'] === $profile['namespace'] && in_array($rule['field'], $columns, true)) {
                    $fields[$rule['field']] = true;
                }
            }
            $title = in_array($profile['title_column'], $columns, true) ? $profile['title_column'] : '';
            if ([] === $fields && '' === $title) {
                continue;
            }
            $select = ['id'];
            foreach (array_keys($fields) as $f) {
                $select[] = '`' . $f . '`';
            }
            if ('' !== $title) {
                $select[] = '`' . $title . '` AS __title';
            }
            try {
                $placeholders = implode(',', array_fill(0, count($dataIds), '?'));
                $rows = rex_sql::factory()->getArray('SELECT ' . implode(', ', $select) . ' FROM `' . $profile['table'] . '` WHERE id IN (' . $placeholders . ')', array_keys($dataIds));
            } catch (Throwable) {
                continue;
            }
            foreach ($rows as $row) {
                $out[$profileId][(int) $row['id']] = array_map('strval', $row);
            }
        }
        return $out;
    }

    private static function article(string $host, string $path, bool $hostKnown): ?rex_article
    {
        if (!YRewriteHelper::isAvailable()) {
            return null;
        }
        $relative = ltrim($path, '/');
        try {
            $found = null;
            foreach (rex_yrewrite::getDomains() as $domain) {
                if ('default' === $domain->getName()) {
                    continue;
                }
                if ($hostKnown && YRewriteHelper::normalizeHost($domain->getHost()) !== $host) {
                    continue;
                }
                $hit = null;
                if ('' === $relative) {
                    $hit = [$domain->getStartId() => $domain->getStartClang()];
                } else {
                    foreach (array_unique([$relative, rtrim($relative, '/') . '/', rtrim($relative, '/')]) as $candidate) {
                        $r = rex_yrewrite::getArticleIdByUrl($domain, $candidate);
                        if (is_array($r) && [] !== $r) {
                            $hit = $r;
                            break;
                        }
                    }
                }
                if (null === $hit) {
                    continue;
                }
                if (null !== $found && !$hostKnown) {
                    // mehrdeutig ohne bekannten Host
                    return null;
                }
                $found = rex_article::get((int) array_key_first($hit), (int) reset($hit));
                if ($hostKnown) {
                    break;
                }
            }
            return $found;
        } catch (Throwable) {
            return null;
        }
    }

    private static function yformEditUrl(string $table, int $id): string
    {
        if (!rex_addon::exists('yform') || !rex_addon::get('yform')->isAvailable()) {
            return '';
        }
        return rex_url::backendPage('yform/manager/data_edit', ['table_name' => $table, 'data_id' => $id, 'func' => 'edit'], false);
    }

    private static function likeEscape(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    /**
     * Label-Vorschläge je Profil (Name des Profil-Artikels), für „Vorschläge übernehmen“.
     *
     * @return array<string, string> namespace => Vorschlag
     */
    public static function suggestions(): array
    {
        $out = [];
        foreach (self::profiles() as $profile) {
            $article = rex_article::get($profile['article_id'], $profile['clang_id']);
            $out[$profile['namespace']] = null !== $article ? trim($article->getName()) : ucfirst($profile['namespace']);
        }
        return $out;
    }
}
