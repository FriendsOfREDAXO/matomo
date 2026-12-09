<?php

use FriendsOfRedaxo\Matomo\AdminReset;
use FriendsOfRedaxo\Matomo\AutoLogin;
use FriendsOfRedaxo\Matomo\Kpis;
use FriendsOfRedaxo\Matomo\MatomoApi;
use FriendsOfRedaxo\Matomo\MatomoReport;
use FriendsOfRedaxo\Matomo\MatomoStatsApi;
use FriendsOfRedaxo\Matomo\UserAccess;

$addon = rex_addon::get('matomo');

$matomo_url = (string) rex_config::get('matomo', 'matomo_url', '');
$admin_token = (string) rex_config::get('matomo', 'admin_token', '');
$matomo_path = (string) rex_config::get('matomo', 'matomo_path', '');

$matomo_ready = false;
if ('' !== $matomo_url && '' !== $admin_token) {
    $matomo_ready = '' === $matomo_path || file_exists(rex_path::frontend($matomo_path . '/index.php'));
}
if (!$matomo_ready) {
    echo rex_view::warning(rex_i18n::rawMsg('matomo_not_configured', rex_url::backendPage('matomo/settings')));
    return;
}

$user = rex::getUser();
$is_admin = $user instanceof rex_user && $user->isAdmin();

// Mein Matomo-Zugang: Login und Passwort anzeigen, Passwort ändern (per API, auch bei externem Matomo)
$my_access = UserAccess::forCurrentUser();
$self_csrf = rex_csrf_token::factory('matomo_self');
$self_password_shown = null;
if ($user instanceof rex_user && null === $my_access && 'link' === rex_post('matomo_self_action', 'string', '')) {
    if (!$self_csrf->isValid()) {
        echo rex_view::error(rex_i18n::msg('csrf_token_invalid'));
    } else {
        try {
            $my_access = UserAccess::link($matomo_url, $user, rex_post('link_login', 'string', ''), rex_post('link_password', 'string', ''));
            echo rex_view::success($addon->i18n('matomo_self_linked', $my_access['login']));
        } catch (Exception $e) {
            echo rex_view::error($addon->i18n('matomo_self_link_failed', $e->getMessage()));
        }
    }
}
if ($user instanceof rex_user && null !== $my_access && !isset($my_access['role_id']) && 'password' === rex_post('matomo_self_action', 'string', '')) {
    if (!$self_csrf->isValid()) {
        echo rex_view::error(rex_i18n::msg('csrf_token_invalid'));
    } else {
        try {
            $self_password_shown = UserAccess::setPassword(new MatomoApi($matomo_url, $admin_token), $matomo_url, $user->getId(), rex_post('own_password', 'string', ''));
            $my_access = UserAccess::forCurrentUser();
            echo rex_view::success($addon->i18n('matomo_self_password_set', $my_access['login'] ?? ''));
        } catch (Exception $e) {
            $my_access = UserAccess::forCurrentUser();
            echo rex_view::error($addon->i18n('matomo_self_password_failed', $e->getMessage()));
        }
    }
}

// Nur die Website-Liste wird synchron geladen (ein API-Aufruf), alle Kennzahlen kommen per Ajax.
try {
    $sites = MatomoStatsApi::allowedSites(new MatomoApi($matomo_url, $admin_token));
} catch (Exception $e) {
    echo rex_view::error($addon->i18n('matomo_overview_load_error', $e->getMessage()));
    return;
}

if ([] === $sites) {
    echo rex_view::info('<strong>' . $addon->i18n('matomo_no_domains_available') . ':</strong> ' . $addon->i18n('matomo_no_domains_configured'));
    if ($is_admin) {
        echo '<a class="btn btn-primary" href="' . rex_url::backendPage('matomo/domains') . '"><i class="fa fa-plus"></i> ' . $addon->i18n('matomo_add_domain') . '</a>';
    }
    return;
}

$ranges = [
    'today' => $addon->i18n('matomo_range_today'),
    'yesterday' => $addon->i18n('matomo_range_yesterday'),
    'week' => $addon->i18n('matomo_range_week'),
    'last7' => $addon->i18n('matomo_range_last7'),
    'last30' => $addon->i18n('matomo_range_last30'),
    'last90' => $addon->i18n('matomo_range_last90'),
    'month' => $addon->i18n('matomo_range_month'),
    'lastmonth' => $addon->i18n('matomo_range_lastmonth'),
    'year' => $addon->i18n('matomo_range_year'),
];

$i18n = [];
foreach ([
    'visits', 'unique_visitors', 'actions', 'bounce_rate', 'avg_duration', 'actions_per_visit', 'conversions', 'conversion_rate',
    'vs_previous', 'no_data', 'loading', 'error_prefix', 'hits', 'page', 'referrer_direct', 'domain', 'open', 'updated',
    'chart_visits', 'chart_actions', 'hour_suffix', 'table_view', 'chart_view', 'referrer_websites', 'by_hour', 'by_weekday', 'unique_unavailable', 'page_home',
] as $key) {
    $i18n[$key] = $addon->i18n('matomo_ov_' . $key);
}
foreach (['all', 'unlabeled', 'search', 'sort_hits', 'sort_visits', 'sort_time', 'sort_title', 'open_page', 'edit', 'urls', 'count', 'more', 'limit_hint', 'avg_time'] as $key) {
    $i18n['content_' . $key] = $addon->i18n('matomo_content_' . $key);
}
foreach (array_keys(Kpis::CATALOG) as $key) {
    $i18n['kpi_' . $key] = $addon->i18n('matomo_kpi_' . $key);
}
$cards = MatomoReport::cards();

$config = [
    'endpoint' => rex_url::backendController(['rex-api-call' => 'matomo_stats']),
    'sites' => array_map(static fn (array $s): array => [
        'id' => (int) $s['idsite'],
        'name' => (string) $s['name'],
        'host' => (string) parse_url((string) ($s['main_url'] ?? ''), PHP_URL_HOST),
    ], $sites),
    'openUrlAll' => UserAccess::openUrl((int) ($sites[0]['idsite'] ?? 0)),
    'autoLogin' => AutoLogin::credentialsForCurrentUser(),
    'showTopPages' => (bool) rex_config::get('matomo', 'show_top_pages', true),
    'locale' => str_replace('_', '-', rex_i18n::getLocale()),
    'reportEndpoint' => MatomoReport::available() ? rex_url::backendController(['rex-api-call' => 'matomo_report']) : '',
    'i18n' => $i18n,
];

$card = static function (string $id, string $title, string $icon, string $extra = ''): string {
    return '<div class="panel panel-default matomo-ov-card" data-matomo-part="' . $id . '">'
        . '<div class="panel-heading"><h3 class="panel-title"><i class="fa ' . $icon . '"></i> ' . rex_escape($title) . $extra . '</h3></div>'
        . '<div class="panel-body matomo-ov-body"><div class="matomo-ov-skeleton"></div></div></div>';
};
?>
<div class="matomo-ov" id="matomo-overview" data-config="<?= rex_escape(json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>">

    <div class="matomo-ov-toolbar">
        <div class="matomo-ov-filters">
            <label for="matomo-ov-site" class="sr-only"><?= $addon->i18n('matomo_ov_domain') ?></label>
            <select id="matomo-ov-site" class="form-control input-sm" data-matomo-filter="site">
                <option value="0"><?= $addon->i18n('matomo_ov_all_domains') ?> (<?= count($sites) ?>)</option>
                <?php foreach ($config['sites'] as $s): ?>
                    <option value="<?= $s['id'] ?>"><?= rex_escape('' !== $s['host'] ? $s['host'] : $s['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <label for="matomo-ov-range" class="sr-only"><?= $addon->i18n('matomo_ov_range') ?></label>
            <select id="matomo-ov-range" class="form-control input-sm" data-matomo-filter="range">
                <?php foreach ($ranges as $key => $label): ?>
                    <option value="<?= $key ?>"<?= 'last7' === $key ? ' selected' : '' ?>><?= rex_escape($label) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="btn btn-default btn-sm" data-matomo-refresh title="<?= rex_escape($addon->i18n('matomo_ov_refresh')) ?>"><i class="fa fa-sync"></i></button>
            <span class="matomo-ov-updated text-muted" data-matomo-updated></span>
        </div>
        <div class="matomo-ov-actions">
            <?php if ('' !== $config['reportEndpoint']): ?>
                <a href="<?= rex_escape($config['reportEndpoint']) ?>" class="btn btn-default btn-sm" data-matomo-report><i class="fa fa-file-pdf"></i> <?= $addon->i18n('matomo_report_button') ?></a>
            <?php endif; ?>
            <?php if (null !== $config['autoLogin']): ?>
                <?= AutoLogin::form(0, $addon->i18n('matomo_open_matomo')) ?>
            <?php else: ?>
                <a href="<?= rex_escape($config['openUrlAll']) ?>" target="_blank" class="btn btn-primary btn-sm" data-matomo-open><i class="fa fa-external-link-alt"></i> <?= $addon->i18n('matomo_open_matomo') ?></a>
            <?php endif; ?>
            <?php if ($is_admin): ?>
                <a href="<?= rex_url::backendPage('matomo/domains') ?>" class="btn btn-default btn-sm"><i class="fa fa-sitemap"></i> <?= $addon->i18n('matomo_manage_domains') ?></a>
            <?php endif; ?>
        </div>
    </div>

    <div class="matomo-ov-kpis" data-matomo-part="summary">
        <?php for ($i = 0, $n = count(Kpis::forSites(array_column($config['sites'], 'id'))); $i < $n; ++$i): ?>
            <div class="matomo-ov-kpi"><div class="matomo-ov-skeleton"></div></div>
        <?php endfor; ?>
    </div>

    <?= $card('chart', $addon->i18n('matomo_ov_trend'), 'fa-chart-line', '<span class="matomo-ov-card-tools"><button type="button" class="btn btn-link btn-xs" data-matomo-toggle-table>' . rex_escape($addon->i18n('matomo_ov_table_view')) . '</button></span>') ?>

    <?php if ($cards['content']): ?>
        <?= $card('content', $addon->i18n('matomo_card_content'), 'fa-newspaper') ?>
    <?php endif; ?>

    <div class="matomo-ov-grid">
        <?php if ($config['showTopPages']): ?>
            <div class="matomo-ov-grid-wide"><?= $card('pages', $addon->i18n('matomo_ov_top_pages'), 'fa-file-alt') ?></div>
        <?php endif; ?>
        <div class="matomo-ov-grid-wide"><?= $card('times', $addon->i18n('matomo_ov_times'), 'fa-clock') ?></div>
        <?= $card('referrers', $addon->i18n('matomo_ov_referrers'), 'fa-share-alt') ?>
        <?= $card('devices', $addon->i18n('matomo_ov_devices'), 'fa-mobile-alt') ?>
        <?= $card('countries', $addon->i18n('matomo_ov_countries'), 'fa-globe') ?>
        <?php foreach (['search' => 'fa-search', 'downloads' => 'fa-download', 'outlinks' => 'fa-external-link-alt'] as $key => $icon): ?>
            <?php if ($cards[$key]): ?>
                <?= $card($key, $addon->i18n('matomo_card_' . $key), $icon) ?>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <?= $card('sites', $addon->i18n('matomo_domain_statistics'), 'fa-sitemap') ?>

    <?php if (null === $my_access && $user instanceof rex_user): ?>
    <details class="panel panel-default matomo-ov-self">
        <summary class="panel-heading" style="cursor:pointer"><h3 class="panel-title" style="display:inline"><i class="fa fa-user"></i> <?= $addon->i18n('matomo_self_title') ?></h3></summary>
        <div class="panel-body">
            <p><?= $addon->i18n('matomo_self_link_intro') ?></p>
            <form method="post" class="form-inline" autocomplete="off">
                <input type="hidden" name="matomo_self_action" value="link">
                <?= $self_csrf->getHiddenField() ?>
                <input type="text" name="link_login" class="form-control input-sm" value="<?= rex_escape(UserAccess::matomoLogin($user)) ?>" placeholder="<?= rex_escape($addon->i18n('matomo_self_login')) ?>" autocomplete="off">
                <input type="password" name="link_password" class="form-control input-sm" placeholder="<?= rex_escape($addon->i18n('matomo_self_password_label')) ?>" autocomplete="new-password">
                <button type="submit" class="btn btn-default btn-sm"><i class="fa fa-link"></i> <?= $addon->i18n('matomo_self_link_button') ?></button>
            </form>
        </div>
    </details>
    <?php endif; ?>
    <?php if (null !== $my_access): ?>
    <details class="panel panel-default matomo-ov-self"<?= null !== $self_password_shown ? ' open' : '' ?>>
        <summary class="panel-heading" style="cursor:pointer"><h3 class="panel-title" style="display:inline"><i class="fa fa-user"></i> <?= $addon->i18n('matomo_self_title') ?></h3></summary>
        <div class="panel-body">
            <div class="row">
                <div class="col-sm-6">
                    <p><?= $addon->i18n(isset($my_access['role_id']) ? 'matomo_self_role_intro' : 'matomo_self_intro') ?></p>
                    <table class="table table-condensed" style="margin-bottom:10px">
                        <tr><td><?= $addon->i18n('matomo_self_url') ?></td><td><a href="<?= rex_escape(rtrim($matomo_url, '/') . '/') ?>" target="_blank"><?= rex_escape(rtrim($matomo_url, '/') . '/') ?></a></td></tr>
                        <tr><td><?= $addon->i18n('matomo_self_login') ?></td><td><code><?= rex_escape($my_access['login']) ?></code></td></tr>
                        <tr><td><?= $addon->i18n('matomo_self_password_label') ?></td><td>
                            <?php if ('' !== $my_access['password']): ?>
                                <code class="matomo-self-secret" data-secret="<?= rex_escape($my_access['password']) ?>">••••••••••</code>
                                <button type="button" class="btn btn-default btn-xs" data-matomo-reveal><i class="fa fa-eye"></i> <?= $addon->i18n('matomo_self_password_show') ?></button>
                            <?php else: ?>
                                <span class="text-muted"><?= $addon->i18n('matomo_self_password_unknown') ?></span>
                            <?php endif; ?>
                        </td></tr>
                        <tr><td><?= $addon->i18n('matomo_self_sites') ?></td><td><?= [] === $my_access['sites'] ? rex_escape($addon->i18n('matomo_setup_access_sites_all')) : rex_escape(implode(', ', array_map(static fn (array $s): string => '' !== $s['host'] ? $s['host'] : $s['name'], array_filter($config['sites'], static fn (array $s): bool => in_array($s['id'], $my_access['sites'], true))))) ?></td></tr>
                    </table>
                    <?= AutoLogin::form(0, $addon->i18n('matomo_autologin_open')) ?>
                    <a href="<?= rex_escape(rtrim($matomo_url, '/') . '/') ?>" target="_blank" class="btn btn-default btn-sm"><i class="fa fa-external-link-alt"></i> <?= $addon->i18n('matomo_self_login_link') ?></a>
                </div>
                <div class="col-sm-6">
                    <?php if (isset($my_access['role_id'])): ?>
                        <p class="text-muted"><i class="fa fa-users"></i> <?= $addon->i18n('matomo_self_role_note', UserAccess::redaxoRoles()[$my_access['role_id']] ?? '') ?></p>
                    <?php else: ?>
                    <form method="post" class="rex-form" autocomplete="off">
                        <input type="hidden" name="matomo_self_action" value="password">
                        <?= $self_csrf->getHiddenField() ?>
                        <div class="form-group">
                            <label for="matomo-own-password"><?= $addon->i18n('matomo_self_password') ?></label>
                            <input type="password" id="matomo-own-password" name="own_password" class="form-control" minlength="8" autocomplete="new-password" placeholder="<?= rex_escape($addon->i18n('matomo_self_password_placeholder')) ?>">
                            <p class="help-block"><?= $addon->i18n('matomo_self_password_help') ?></p>
                        </div>
                        <button type="submit" class="btn btn-default btn-sm"><i class="fa fa-key"></i> <?= $addon->i18n('matomo_self_password_button') ?></button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </details>
    <script>
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-matomo-reveal]');
        if (!btn) { return; }
        var code = btn.parentNode.querySelector('.matomo-self-secret');
        var shown = code.textContent !== '••••••••••';
        code.textContent = shown ? '••••••••••' : code.getAttribute('data-secret');
        btn.querySelector('.fa').className = shown ? 'fa fa-eye' : 'fa fa-eye-slash';
    });
    </script>
    <?php endif; ?>
</div>
