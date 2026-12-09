<?php

/**
 * Auswertung: Kennzahlen je Website, Abschnitte der Übersicht, Labels für Inhalte, PDF-Bericht.
 */

use FriendsOfRedaxo\Matomo\ContentLabels;
use FriendsOfRedaxo\Matomo\Kpis;
use FriendsOfRedaxo\Matomo\MatomoApi;
use FriendsOfRedaxo\Matomo\MatomoReport;
use FriendsOfRedaxo\Matomo\MatomoStatsApi;

$addon = rex_addon::get('matomo');
$csrf = rex_csrf_token::factory('matomo_evaluation');
$matomo_url = (string) rex_config::get('matomo', 'matomo_url', '');
$admin_token = (string) rex_config::get('matomo', 'admin_token', '');

if ('' === $matomo_url || '' === $admin_token) {
    echo rex_view::warning(rex_i18n::rawMsg('matomo_not_configured', rex_url::backendPage('matomo/settings')));
    return;
}

try {
    $sites = MatomoStatsApi::visibleSites((new MatomoApi($matomo_url, $admin_token))->getSites());
} catch (Exception $e) {
    echo rex_view::error($addon->i18n('matomo_overview_load_error', $e->getMessage()));
    return;
}

$profiles = ContentLabels::profiles();
$profileColumns = [];
foreach ($profiles as $profile) {
    try {
        $profileColumns[$profile['namespace']] = '' !== $profile['table'] ? array_column(rex_sql::showColumns($profile['table']), 'name') : [];
    } catch (Throwable) {
        $profileColumns[$profile['namespace']] = [];
    }
}

if (rex_post('save_evaluation', 'boolean')) {
    if (!$csrf->isValid()) {
        echo rex_view::error(rex_i18n::msg('csrf_token_invalid'));
    } else {
        // Kennzahlen: Standard und je Website (leer = Standard)
        $kpiPost = rex_post('kpis', 'array', []);
        $kpis = ['default' => array_values(array_intersect(array_keys(Kpis::CATALOG), (array) ($kpiPost['default'] ?? []))), 'sites' => []];
        foreach ($sites as $site) {
            $id = (int) $site['idsite'];
            $keys = array_values(array_intersect(array_keys(Kpis::CATALOG), (array) ($kpiPost['site'][$id] ?? [])));
            if ([] !== $keys) {
                $kpis['sites'][$id] = $keys;
            }
        }
        rex_config::set('matomo', Kpis::CONFIG_KEY, $kpis);

        // Abschnitte der Übersicht
        $cards = [];
        foreach (MatomoReport::CARDS as $card) {
            $cards[$card] = rex_post('card_' . $card, 'boolean', false);
        }
        rex_config::set('matomo', 'cards', $cards);

        // Labels
        $labels = ['profiles' => [], 'rules' => [], 'patterns' => [], 'article_label' => trim(rex_post('article_label', 'string', ''))];
        foreach (rex_post('profile_label', 'array', []) as $ns => $label) {
            if (isset($profileColumns[(string) $ns]) && '' !== trim((string) $label)) {
                $labels['profiles'][(string) $ns] = trim((string) $label);
            }
        }
        foreach (rex_post('rules', 'array', []) as $rule) {
            $rule = is_array($rule) ? $rule : [];
            $ns = (string) ($rule['profile'] ?? '');
            $field = (string) ($rule['field'] ?? '');
            if (isset($profileColumns[$ns]) && in_array($field, $profileColumns[$ns], true) && '' !== trim((string) ($rule['values'] ?? '')) && '' !== trim((string) ($rule['label'] ?? ''))) {
                $labels['rules'][] = ['profile' => $ns, 'field' => $field, 'values' => trim((string) $rule['values']), 'label' => trim((string) $rule['label'])];
            }
        }
        foreach (rex_post('patterns', 'array', []) as $pattern) {
            $pattern = is_array($pattern) ? $pattern : [];
            if ('' !== trim((string) ($pattern['pattern'] ?? '')) && '' !== trim((string) ($pattern['label'] ?? ''))) {
                $labels['patterns'][] = ['pattern' => trim((string) $pattern['pattern']), 'label' => trim((string) $pattern['label'])];
            }
        }
        ContentLabels::save($labels);

        // PDF-Bericht
        rex_config::set('matomo', 'report_title', trim(rex_post('report_title', 'string', '')));
        rex_config::set('matomo', 'report_footer', trim(rex_post('report_footer', 'string', '')));

        echo rex_view::success($addon->i18n('matomo_ev_saved'));
    }
}

$kpiConfig = Kpis::config();
$labelConfig = ContentLabels::config();
$cards = MatomoReport::cards();
$suggestions = ContentLabels::suggestions();
$hostOf = static fn (array $s): string => (string) (parse_url((string) ($s['main_url'] ?? ''), PHP_URL_HOST) ?: $s['name']);

// ---------------------------------------------------------------- Kennzahlen (Matrix: Standard + je Website)
$matrix = '<div class="table-responsive"><table class="table table-condensed table-hover matomo-ev-matrix"><thead><tr><th>' . $addon->i18n('matomo_ev_kpi') . '</th><th class="text-center">' . $addon->i18n('matomo_ev_default') . '</th>';
foreach ($sites as $site) {
    $matrix .= '<th class="text-center">' . rex_escape($hostOf($site)) . '</th>';
}
$matrix .= '</tr></thead><tbody>';
foreach (array_keys(Kpis::CATALOG) as $key) {
    $matrix .= '<tr><td>' . rex_escape($addon->i18n('matomo_kpi_' . $key)) . ' <small class="text-muted">' . rex_escape($addon->i18n('matomo_kpi_' . $key . '_help')) . '</small></td>';
    $matrix .= '<td class="text-center"><input type="checkbox" name="kpis[default][]" value="' . $key . '"' . (in_array($key, $kpiConfig['default'], true) ? ' checked' : '') . ' aria-label="' . rex_escape($addon->i18n('matomo_ev_default')) . '"></td>';
    foreach ($sites as $site) {
        $id = (int) $site['idsite'];
        $matrix .= '<td class="text-center"><input type="checkbox" name="kpis[site][' . $id . '][]" value="' . $key . '"' . (in_array($key, $kpiConfig['sites'][$id] ?? [], true) ? ' checked' : '') . ' aria-label="' . rex_escape($hostOf($site)) . '"></td>';
    }
    $matrix .= '</tr>';
}
$matrix .= '</tbody></table></div><p class="help-block">' . $addon->i18n('matomo_ev_kpi_help') . '</p>';

// ---------------------------------------------------------------- Abschnitte
$cardsHtml = '';
foreach (MatomoReport::CARDS as $card) {
    $cardsHtml .= '<div class="checkbox"><label><input type="checkbox" name="card_' . $card . '" value="1"' . ($cards[$card] ? ' checked' : '') . '> <strong>' . rex_escape($addon->i18n('matomo_card_' . $card)) . '</strong> <span class="text-muted">– ' . rex_escape($addon->i18n('matomo_card_' . $card . '_help')) . '</span></label></div>';
}

// ---------------------------------------------------------------- Labels
$labelsHtml = '<div class="form-group"><label for="matomo-article-label">' . $addon->i18n('matomo_ev_article_label') . '</label>'
    . '<input type="text" class="form-control" id="matomo-article-label" name="article_label" value="' . rex_escape($labelConfig['article_label']) . '" placeholder="' . rex_escape($addon->i18n('matomo_ev_article_label_placeholder')) . '" style="max-width:320px">'
    . '<p class="help-block">' . $addon->i18n('matomo_ev_article_label_help') . '</p></div>';

if ([] !== $profiles) {
    $labelsHtml .= '<h4>' . $addon->i18n('matomo_ev_profiles') . '</h4><p class="help-block">' . $addon->i18n('matomo_ev_profiles_help') . '</p>'
        . '<table class="table table-condensed"><thead><tr><th>' . $addon->i18n('matomo_ev_profile') . '</th><th>' . $addon->i18n('matomo_ev_profile_page') . '</th><th>' . $addon->i18n('matomo_ev_label') . '</th></tr></thead><tbody>';
    foreach ($profiles as $profile) {
        $labelsHtml .= '<tr><td><code>' . rex_escape($profile['namespace']) . '</code><br><small class="text-muted">' . rex_escape($profile['table']) . '</small></td>'
            . '<td><small>' . rex_escape($profile['host'] . $profile['base_path']) . '</small></td>'
            . '<td><input type="text" class="form-control input-sm" name="profile_label[' . rex_escape($profile['namespace']) . ']" value="' . rex_escape($labelConfig['profiles'][$profile['namespace']] ?? '') . '" placeholder="' . rex_escape($suggestions[$profile['namespace']] ?? '') . '" data-matomo-suggest="' . rex_escape($suggestions[$profile['namespace']] ?? '') . '"></td></tr>';
    }
    $labelsHtml .= '</tbody></table><button type="button" class="btn btn-default btn-xs" data-matomo-apply-suggestions><i class="fa fa-magic"></i> ' . $addon->i18n('matomo_ev_apply_suggestions') . '</button>';

    // Regeln
    $profileOptions = static function (string $current) use ($profiles): string {
        $o = '<option value=""></option>';
        foreach ($profiles as $p) {
            $o .= '<option value="' . rex_escape($p['namespace']) . '"' . ($p['namespace'] === $current ? ' selected' : '') . '>' . rex_escape($p['namespace']) . '</option>';
        }
        return $o;
    };
    // Gleiche Spaltennamen kommen in mehreren Profilen vor (z. B. mehrere Profile auf derselben Tabelle):
    // nur im Profil der Regel als ausgewählt markieren
    $fieldOptions = static function (string $currentProfile, string $current) use ($profileColumns): string {
        $o = '<option value=""></option>';
        foreach ($profileColumns as $ns => $columns) {
            $o .= '<optgroup label="' . rex_escape($ns) . '" data-profile="' . rex_escape($ns) . '">';
            foreach ($columns as $c) {
                $o .= '<option value="' . rex_escape($c) . '"' . ($ns === $currentProfile && $c === $current ? ' selected' : '') . '>' . rex_escape($c) . '</option>';
            }
            $o .= '</optgroup>';
        }
        return $o;
    };
    $rules = $labelConfig['rules'];
    for ($i = 0; $i < 3; ++$i) {
        $rules[] = ['profile' => '', 'field' => '', 'values' => '', 'label' => ''];
    }
    $labelsHtml .= '<h4 style="margin-top:24px">' . $addon->i18n('matomo_ev_rules') . '</h4><p class="help-block">' . $addon->i18n('matomo_ev_rules_help') . '</p>'
        . '<table class="table table-condensed matomo-ev-rules"><thead><tr><th>' . $addon->i18n('matomo_ev_profile') . '</th><th>' . $addon->i18n('matomo_ev_field') . '</th><th>' . $addon->i18n('matomo_ev_values') . '</th><th>' . $addon->i18n('matomo_ev_label') . '</th></tr></thead><tbody>';
    foreach ($rules as $i => $rule) {
        $labelsHtml .= '<tr><td><select class="form-control input-sm" name="rules[' . $i . '][profile]" data-matomo-rule-profile>' . $profileOptions($rule['profile']) . '</select></td>'
            . '<td><select class="form-control input-sm" name="rules[' . $i . '][field]" data-matomo-rule-field>' . $fieldOptions($rule['profile'], $rule['field']) . '</select></td>'
            . '<td><input type="text" class="form-control input-sm" name="rules[' . $i . '][values]" value="' . rex_escape($rule['values']) . '" placeholder="6, 21"></td>'
            . '<td><input type="text" class="form-control input-sm" name="rules[' . $i . '][label]" value="' . rex_escape($rule['label']) . '"></td></tr>';
    }
    $labelsHtml .= '</tbody></table>';
} else {
    $labelsHtml .= '<p class="text-muted">' . $addon->i18n('matomo_ev_no_url_addon') . '</p>';
}

$patterns = $labelConfig['patterns'];
for ($i = 0; $i < 3; ++$i) {
    $patterns[] = ['pattern' => '', 'label' => ''];
}
$labelsHtml .= '<h4 style="margin-top:24px">' . $addon->i18n('matomo_ev_patterns') . '</h4><p class="help-block">' . $addon->i18n('matomo_ev_patterns_help') . '</p>'
    . '<table class="table table-condensed"><thead><tr><th>' . $addon->i18n('matomo_ev_pattern') . '</th><th>' . $addon->i18n('matomo_ev_label') . '</th></tr></thead><tbody>';
foreach ($patterns as $i => $pattern) {
    $labelsHtml .= '<tr><td><input type="text" class="form-control input-sm" name="patterns[' . $i . '][pattern]" value="' . rex_escape($pattern['pattern']) . '" placeholder="/presse/"></td>'
        . '<td><input type="text" class="form-control input-sm" name="patterns[' . $i . '][label]" value="' . rex_escape($pattern['label']) . '"></td></tr>';
}
$labelsHtml .= '</tbody></table>';

// ---------------------------------------------------------------- PDF-Bericht
$pdfHtml = MatomoReport::available()
    ? '<p>' . $addon->i18n('matomo_ev_pdf_intro') . '</p>'
        . '<div class="form-group"><label for="matomo-report-title">' . $addon->i18n('matomo_ev_report_title') . '</label><input type="text" class="form-control" id="matomo-report-title" name="report_title" value="' . rex_escape((string) rex_config::get('matomo', 'report_title', '')) . '" placeholder="' . rex_escape($addon->i18n('matomo_report_default_title')) . '" style="max-width:480px"></div>'
        . '<div class="form-group"><label for="matomo-report-footer">' . $addon->i18n('matomo_ev_report_footer') . '</label><input type="text" class="form-control" id="matomo-report-footer" name="report_footer" value="' . rex_escape((string) rex_config::get('matomo', 'report_footer', '')) . '" style="max-width:480px"><p class="help-block">' . $addon->i18n('matomo_ev_report_footer_help') . '</p></div>'
    : '<p class="text-muted">' . $addon->i18n('matomo_ev_pdf_unavailable') . '</p>';

$section = static function (string $title, string $body): string {
    $f = new rex_fragment();
    $f->setVar('title', $title, false);
    $f->setVar('body', $body, false);
    return $f->parse('core/page/section.php');
};
?>
<form method="post" class="rex-form" autocomplete="off">
    <?= $csrf->getHiddenField() ?>
    <input type="hidden" name="save_evaluation" value="1">
    <?= $section($addon->i18n('matomo_ev_kpis'), $matrix) ?>
    <?= $section($addon->i18n('matomo_ev_cards'), $cardsHtml) ?>
    <?= $section($addon->i18n('matomo_ev_labels'), $labelsHtml) ?>
    <?= $section($addon->i18n('matomo_ev_pdf'), $pdfHtml) ?>
    <p><button type="submit" class="btn btn-save"><i class="rex-icon rex-icon-save"></i> <?= $addon->i18n('matomo_ev_save') ?></button></p>
</form>
