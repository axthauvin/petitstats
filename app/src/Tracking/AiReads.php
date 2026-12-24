<?php

declare(strict_types=1);

namespace Petitstats\Tracking;

use Petitstats\Database\Connections;
use Petitstats\Sites\SiteRegistry;

/**
 * Pages opened by AI assistants and crawlers, reported to ai.php by the
 * website's own server: these robots do not run the tracking script.
 */
final class AiReads
{
    public const REPORTS_PER_MINUTE = 600;

    /** Images, scripts, feeds and the like are not pages. */
    private const NOT_A_PAGE = '~\.(?:js|mjs|css|map|json|xml|txt|ico|png|jpe?g|gif|svg|webp|avif|woff2?|ttf|mp4|webm|mp3|pdf|zip)$~i';

    /** Answers a request: JSON with site_id, key, path, user_agent and ip. */
    public static function handle(string $body): TrackingResponse
    {
        $report = json_decode($body, true);
        $field = static fn(string $name): string => is_array($report) && is_string($report[$name] ?? null) ? trim($report[$name]) : '';

        $site = $field('site_id') === '' ? null : SiteRegistry::find($field('site_id'));
        $key = (string) ($site['server_key'] ?? '');
        // The same answer in both cases, not to tell which websites exist.
        if ($site === null || $key === '' || !hash_equals($key, $field('key'))) {
            return new TrackingResponse(403, ['error' => 'Unknown website or invalid key. Copy the code again from the AI traffic page of your Petitstats dashboard.']);
        }
        $path = self::path($field('path'));
        if ($path === null) {
            return new TrackingResponse(400, ['error' => 'Send the path of the page that was read, such as "/pricing".']);
        }
        $agent = AiAgents::match($field('user_agent'));
        if ($agent === null) {
            return new TrackingResponse(200, ['ignored' => 'not_an_ai_robot']);
        }
        if (preg_match(self::NOT_A_PAGE, $path)) {
            return new TrackingResponse(200, ['ignored' => 'not_a_page']);
        }

        $db = Connections::forSite((string) $site['id']);
        if (!(new RateLimiter($db, self::REPORTS_PER_MINUTE))->allow('ai-reads')) {
            return new TrackingResponse(429, ['error' => 'Rate limit exceeded.']);
        }
        // The address only serves to check the robot: it is not stored.
        $verified = $agent['ranges'] === null ? null : PublishedAddresses::contains($agent['ranges'], $field('ip'));
        $stmt = $db->prepare('INSERT INTO ai_reads (agent, kind, path, verified) VALUES (:agent, :kind, :path, :verified)');
        $stmt->bindValue(':agent', $agent['id'], SQLITE3_TEXT);
        $stmt->bindValue(':kind', $agent['kind'], SQLITE3_TEXT);
        $stmt->bindValue(':path', $path, SQLITE3_TEXT);
        $stmt->bindValue(':verified', $verified === null ? null : (int) $verified, $verified === null ? SQLITE3_NULL : SQLITE3_INTEGER);
        $stmt->execute();
        return new TrackingResponse(200, ['success' => true, 'robot' => $agent['name'], 'verified' => $verified]);
    }

    /** The path of a page, without what follows "?" or "#", from a path or a full address. */
    private static function path(string $value): ?string
    {
        $value = (string) preg_replace('~^https?://[^/?#]+~i', '', $value);
        $value = (string) preg_replace('/[\x00-\x1F\x7F]/', '', preg_split('/[?#]/', $value, 2)[0] ?? '');
        return str_starts_with($value, '/') ? substr($value, 0, 500) : null;
    }
}
