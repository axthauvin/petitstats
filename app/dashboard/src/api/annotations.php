<?php

declare(strict_types=1);

use Petitstats\Analytics\Annotations;
use Petitstats\Auth\Auth;
use Petitstats\Database\Connections;
use Petitstats\Sites\SiteRegistry;

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../../vendor/autoload.php';
// Notes on public demo sites are readable; writing them needs an account.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    Auth::requireSiteAccess((string) ($_GET['site_id'] ?? ''));
} else {
    Auth::requireLogin();
}

try {
    $payload = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $site = SiteRegistry::requireId($_GET['site_id'] ?? $payload['site_id'] ?? null);
    $db = Connections::forSite($site);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = Annotations::save(
            $db,
            (int) ($payload['id'] ?? 0),
            (string) ($payload['occurred_at'] ?? ''),
            (string) ($payload['network'] ?? 'other'),
            (string) ($payload['url'] ?? ''),
            (string) ($payload['note'] ?? ''),
        );
        echo json_encode(['success' => true, 'id' => $id]);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        Annotations::delete($db, (int) ($_GET['id'] ?? 0));
        echo json_encode(['success' => true]);
        exit;
    }
    echo json_encode(['success' => true, 'annotations' => Annotations::all($db)]);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['error' => $e instanceof InvalidArgumentException ? $e->getMessage() : 'The notes could not be loaded.']);
}
