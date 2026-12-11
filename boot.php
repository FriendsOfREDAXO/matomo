<?php

use FriendsOfRedaxo\Matomo\MatomoInfoCenterWidget;
use FriendsOfRedaxo\Matomo\MatomoDashboardItem;
use FriendsOfRedaxo\Matomo\MatomoProxyApi;
use FriendsOfRedaxo\Matomo\MatomoEventApi;
use FriendsOfRedaxo\Matomo\MatomoReportApi;
use FriendsOfRedaxo\Matomo\MatomoStatsApi;
use FriendsOfRedaxo\Matomo\Tracker;

// API-Funktionen registrieren
rex_api_function::register('matomo_proxy', MatomoProxyApi::class);
rex_api_function::register('matomo_event', MatomoEventApi::class);
rex_api_function::register('matomo_stats', MatomoStatsApi::class);
rex_api_function::register('matomo_report', MatomoReportApi::class);
rex_api_function::register('matomo_test_connection', 'rex_api_matomo_test_connection');
rex_api_function::register('matomo_test_proxy', 'rex_api_matomo_test_proxy');

if (rex::isBackend() && str_starts_with((string) rex_be_controller::getCurrentPage(), 'matomo/') && 'matomo/overview' !== rex_be_controller::getCurrentPage()) {
    rex_view::addJsFile(rex_addon::get('matomo')->getAssetsUrl('matomo-config.js'));
}
if (rex::isBackend() && rex_be_controller::getCurrentPage() === 'matomo/overview') {
    rex_view::addCssFile(rex_addon::get('matomo')->getAssetsUrl('matomo-overview.css'));
    rex_view::addJsFile(rex_addon::get('matomo')->getAssetsUrl('matomo-overview.js'));
}

// ── Server-Side Tracking (kein JS, keine Cookies) ──────────────────────────
if (!rex::isBackend() && (bool) rex_config::get('matomo', 'server_side_tracking', false)) {
    rex_extension::register('OUTPUT_FILTER', static function (rex_extension_point $ep): void {
        // Kein Tracking für AJAX-Requests
        if (rex_request::isXmlHttpRequest()) {
            return;
        }

        // Nur echte Artikel-Seiten (kein 404, kein Redirect-only)
        $article = rex_article::getCurrent();
        if ($article === null) {
            return;
        }

        $siteId = (int) rex_config::get('matomo', 'server_side_site_id', 0);
        if ($siteId === 0) {
            return;
        }

        $tracker = Tracker::factory($siteId);
        if ($tracker === null) {
            return;
        }

        // Bots nicht tracken
        if ($tracker->isBot()) {
            return;
        }

        // Referer weiterleiten
        $referer = rex_request::server('HTTP_REFERER', 'string', '');
        if ('' !== $referer) {
            $tracker->setReferer($referer);
        }

        // Aktuell eingeloggten YCom-User tracken (falls YCom verfügbar)
        if (rex_addon::get('ycom')->isAvailable() && class_exists('rex_ycom_auth')) {
            // @phpstan-ignore-next-line
            $ycomUser = rex_ycom_auth::getUser();
            if ($ycomUser !== null) {
                // @phpstan-ignore-next-line
                $tracker->setUserId((string) $ycomUser->getValue('login'));
            }
        }

        $tracker->trackPageView($article->getName());
    });
}

// ── KI-Assistenten (ChatGPT-User, Claude-User …) an Matomo melden ────────
// Diese Assistenten führen kein JavaScript aus und fehlen deshalb im normalen Tracking.
// Nur bei passendem User-Agent wird RESPONSE_SHUTDOWN registriert, die Meldung läuft nach dem Ausliefern.
if (!rex::isBackend()
    && (bool) rex_config::get('matomo', 'ai_assistant_tracking', false)
    && Tracker::isAiAssistantUserAgent(rex_request::server('HTTP_USER_AGENT', 'string', ''))
) {
    rex_extension::register('RESPONSE_SHUTDOWN', static function (rex_extension_point $ep): void {
        $siteId = (int) rex_config::get('matomo', 'server_side_site_id', 0);
        if ($siteId === 0) {
            return;
        }

        $tracker = Tracker::factory($siteId);
        if ($tracker === null) {
            return;
        }

        $start = (float) rex_request::server('REQUEST_TIME_FLOAT', 'float', microtime(true));
        $status = http_response_code();

        $tracker->trackAiAssistantRequest(
            null,
            is_int($status) ? $status : null,
            strlen((string) $ep->getSubject()),
            max(0, (int) round((microtime(true) - $start) * 1000)),
        );
    });
}

// Browser-Event-Tracking-Script wird bewusst NICHT automatisch injiziert.
// Einbindung erfolgt manuell durch den Integrator (Template/Consent-Manager).

if (rex::isBackend()) {
    // Info-Center Widget registrieren (falls Info-Center AddOn vorhanden ist)
    if (rex_addon::get('info_center')->isAvailable()) {
        rex_extension::register('PACKAGES_INCLUDED', function () {
            // Nur registrieren wenn User Berechtigung für Matomo Overview hat
            $user = rex::getUser();
            if (null !== $user && $user->hasPerm('matomo[overview]')) {
                $infoCenter = \KLXM\InfoCenter\InfoCenter::getInstance();
                
                // Matomo Widget registrieren
                $widget = new MatomoInfoCenterWidget();
                $widget->setPriority(3); // Nach Article Widget, vor Upkeep Widget
                $infoCenter->registerWidget($widget);
            }
        });
    }
    
    // Dashboard Widget registrieren (falls Dashboard AddOn vorhanden ist)
    if (rex_addon::get('dashboard')->isAvailable()) {
        rex_extension::register('PACKAGES_INCLUDED', function () {
            // Nur registrieren wenn User Berechtigung für Matomo Overview hat
            $user = rex::getUser();
            if (null !== $user && $user->hasPerm('matomo[overview]')) {
                \FriendsOfRedaxo\Dashboard\Dashboard::addItem(
                    MatomoDashboardItem::factory('matomo-statistics', '📊 ' . rex_i18n::msg('matomo_widget_title'))
                        ->setColumns(2) // Normal breit (2 Spalten)
                );
            }
        }, rex_extension::LATE);
    }
}
