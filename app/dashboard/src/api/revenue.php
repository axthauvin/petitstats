<?php

declare(strict_types=1);

use Petitstats\Analytics\AnalyticsFilters;
use Petitstats\Analytics\Orders;
use Petitstats\Analytics\Period;
use Petitstats\Analytics\SiteAnalytics;
use Petitstats\Auth\Auth;
use Petitstats\Database\Connections;
use Petitstats\Sites\SiteRegistry;

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../../vendor/autoload.php';

// Taking an order back (a test purchase, a refund) deletes analytics data: administrators only.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'DELETE') {
    Auth::requireAdmin();
    try {
        $deleted = Orders::delete(Connections::forSite(SiteRegistry::requireId($_GET['site_id'] ?? null)), (int) ($_GET['id'] ?? 0));
        if ($deleted === 0) {
            http_response_code(404);
            echo json_encode(['error' => 'This order no longer exists.']);
            exit;
        }
        echo json_encode(['success' => true, 'deleted' => $deleted]);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

Auth::requireSiteAccess((string) ($_GET['site_id'] ?? ''));
try {
    $analytics = SiteAnalytics::open($_GET['site_id'] ?? null, Period::fromRequest($_GET), AnalyticsFilters::fromRequest($_GET));
    echo json_encode(['success' => true] + $analytics->revenue(), JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
