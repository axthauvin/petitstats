<?php

declare(strict_types=1);

namespace Petitstats\Tracking;

use Petitstats\Database\DataDirectory;
use Petitstats\Sites\SiteRegistry;

/**
 * The last visit refused because of the domain it came from, so that the
 * onboarding can explain it. One small file per website, whatever the traffic.
 */
final class RefusedVisit
{
    private const KEPT_SECONDS = 3600;
    private const REFRESH_SECONDS = 60;

    /** The caller has checked the tracking key: a stranger must not write here. */
    public static function record(string $siteId, string $host): void
    {
        $path = self::path($siteId);
        $isRecent = is_file($path) && time() - (int) filemtime($path) < self::REFRESH_SECONDS;
        if ((!SiteRegistry::isHost($host) && !TrackingAccess::isLocal($host)) || ($isRecent && file_get_contents($path) === $host)) {
            return;
        }
        // Never worth failing the request for.
        @file_put_contents($path, $host, LOCK_EX);
    }

    /**
     * The domain of a recent refused visit, unless it has been allowed since.
     *
     * @param array<string, mixed> $site
     */
    public static function host(array $site): ?string
    {
        $path = self::path((string) $site['id']);
        clearstatcache(true, $path);
        if (!is_file($path) || time() - (int) filemtime($path) > self::KEPT_SECONDS) {
            return null;
        }
        $host = (string) file_get_contents($path);
        return $host === '' || TrackingAccess::isAllowed($site, $host) ? null : $host;
    }

    public static function forget(string $siteId): void
    {
        if (is_file(self::path($siteId))) {
            @unlink(self::path($siteId));
        }
    }

    private static function path(string $siteId): string
    {
        return DataDirectory::path() . "/{$siteId}.refused.txt";
    }
}
