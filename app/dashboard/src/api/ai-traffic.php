<?php

declare(strict_types=1);

use Petitstats\Analytics\Period;
use Petitstats\Analytics\SiteAnalytics;
use Petitstats\Auth\Auth;
use Petitstats\Sites\SiteRegistry;

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../../vendor/autoload.php';

try {
    // The secret key the website's server signs its reports with: administrators only.
    if (($_GET['action'] ?? '') === 'setup') {
        Auth::requireAdmin();
        $siteId = SiteRegistry::requireId($_GET['site_id'] ?? null);
        header('Cache-Control: no-store');
        echo json_encode(['success' => true, 'site_id' => $siteId, 'key' => SiteRegistry::serverKey($siteId)]);
        exit;
    }
    Auth::requireSiteAccess((string) ($_GET['site_id'] ?? ''));
    $text = static fn(string $name): string => is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
    // Robots have no browser, country or visit: the dashboard filters do not apply to them.
    $analytics = SiteAnalytics::open($_GET['site_id'] ?? null, Period::fromRequest($_GET));
    echo json_encode(['success' => true] + $analytics->aiTraffic($text('agent'), $text('page')), JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
