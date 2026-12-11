<?php

namespace FriendsOfRedaxo\Matomo;

use Exception;
use rex;
use rex_api_exception;
use rex_api_function;
use rex_config;
use rex_request;
use rex_response;

/**
 * PDF-Bericht (pdfout) für eine oder alle erlaubten Websites.
 *
 * Parameter: site (0 = alle erlaubten Websites), range (siehe MatomoStatsApi::RANGES), format (pdf|html).
 */
class MatomoReportApi extends rex_api_function
{
    protected $published = false;

    public function execute()
    {
        $user = rex::getUser();
        if (null === $user || !$user->hasPerm('matomo[overview]')) {
            throw new rex_api_exception('Keine Berechtigung');
        }
        if (PHP_SESSION_ACTIVE === session_status()) {
            session_write_close();
        }

        $siteId = rex_request::get('site', 'int', 0);
        $range = rex_request::get('range', 'string', 'last30');
        if (!in_array($range, MatomoStatsApi::RANGES, true)) {
            $range = 'last30';
        }

        try {
            $api = new MatomoApi((string) rex_config::get('matomo', 'matomo_url', ''), (string) rex_config::get('matomo', 'admin_token', ''));
            $sites = MatomoStatsApi::allowedSites($api);
            if ($siteId > 0) {
                $sites = array_values(array_filter($sites, static fn (array $s): bool => (int) $s['idsite'] === $siteId));
            }
            if ([] === $sites) {
                throw new Exception('Website nicht erlaubt');
            }
            rex_response::cleanOutputBuffers();
            if ('html' === rex_request::get('format', 'string', 'pdf')) {
                rex_response::sendContent(MatomoReport::html($sites, $range), 'text/html');
                exit;
            }
            MatomoReport::send($sites, $range);
        } catch (Exception $e) {
            rex_response::cleanOutputBuffers();
            rex_response::setStatus(rex_response::HTTP_INTERNAL_ERROR);
            rex_response::sendContent('Bericht konnte nicht erstellt werden: ' . $e->getMessage(), 'text/plain');
            exit;
        }
    }

    public function requiresCsrfProtection()
    {
        return false;
    }
}
