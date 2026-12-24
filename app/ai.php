<?php

declare(strict_types=1);

use Petitstats\Tracking\AiReads;

/**
 * Pages read by AI robots, reported by the server of a website. Called by
 * servers only: no CORS, no cookies. The work happens in Petitstats\Tracking\AiReads.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['error' => 'POST required']);
    exit;
}
require_once __DIR__ . '/vendor/autoload.php';

$response = AiReads::handle((string) file_get_contents('php://input'));
http_response_code($response->status);
echo json_encode($response->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
