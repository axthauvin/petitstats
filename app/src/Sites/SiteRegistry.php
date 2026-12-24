<?php

declare(strict_types=1);

namespace Petitstats\Sites;

use InvalidArgumentException;
use Petitstats\Auth\SiteTokens;
use Petitstats\Database\Connections;
use Petitstats\Database\DatabaseConfig;
use Petitstats\Database\DataDirectory;
use Petitstats\Tracking\RefusedVisit;
use RuntimeException;

/** The tracked websites and their settings, kept in sites.json. */
final class SiteRegistry
{
    /** Days of visits a website keeps: about 13 months by default, about 25 at most. */
    public const DEFAULT_RETENTION_DAYS = 395;
    public const MAX_RETENTION_DAYS = 760;

    public static function clampRetention(int $days): int
    {
        return max(1, min(self::MAX_RETENTION_DAYS, $days));
    }

    /** Every website, with the settings added in later versions filled in. */
    public static function all(): array
    {
        $dataDir = DataDirectory::path();
        $sitesFile = self::path();
        $sites = [];

        if (file_exists($sitesFile)) {
            $sites = json_decode(file_get_contents($sitesFile), true) ?: [];
        }

        // Backfill configuration for installations created before protected
        // collection was introduced. The generated key is only exposed to admins.
        $sitesChanged = false;
        foreach ($sites as &$site) {
            if (empty($site['write_key'])) {
                $site['write_key'] = bin2hex(random_bytes(24));
                $sitesChanged = true;
            }
            if (!isset($site['allowed_domains'])) {
                $site['allowed_domains'] = array_filter([self::normalizeHost((string) ($site['domain'] ?? ''))]);
                $sitesChanged = true;
            }
            if (!isset($site['internal_ips'])) {
                $site['internal_ips'] = [];
                $sitesChanged = true;
            }
            if (!isset($site['retention_days'])) {
                $site['retention_days'] = self::DEFAULT_RETENTION_DAYS;
                $sitesChanged = true;
            }
        }
        unset($site);
        if ($sitesChanged) {
            self::save($sites);
        }

        // Auto-discover any .db files inside data/
        $dbFiles = glob("{$dataDir}/*.db") ?: [];
        $knownIds = array_column($sites, 'id');

        foreach ($dbFiles as $file) {
            $base = basename($file, '.db');
            if ($base === 'auth') {
                continue;
            }
            if (!in_array($base, $knownIds)) {
                $sites[] = [
                    'id' => $base,
                    'name' => ucwords(str_replace(['_', '-'], ' ', $base)),
                    'domain' => '',
                    'allowed_domains' => [],
                    'internal_ips' => [],
                    'retention_days' => self::DEFAULT_RETENTION_DAYS,
                    'write_key' => bin2hex(random_bytes(24)),
                    'created_at' => gmdate('Y-m-d H:i:s', filemtime($file)),
                ];
                $sitesChanged = true;
            }
        }
        if ($sitesChanged) {
            self::save($sites);
        }

        return $sites;
    }

    public static function save(array $sites): void
    {
        file_put_contents(self::path(), json_encode($sites, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /** The website with this ID, or null when there is none. */
    public static function find(string $siteId): ?array
    {
        $cleanId = preg_replace('/[^a-zA-Z0-9_\-]/', '', strtolower($siteId));
        foreach (self::all() as $site) {
            if (($site['id'] ?? '') === $cleanId) {
                return $site;
            }
        }
        return null;
    }

    /** The cleaned ID of an existing website, or an error a visitor can read. */
    public static function requireId(?string $siteId): string
    {
        if (empty($siteId) || $siteId === 'all') {
            throw new InvalidArgumentException('Select a website before accessing analytics.');
        }

        $cleanSiteId = preg_replace('/[^a-zA-Z0-9_\-]/', '', strtolower($siteId));
        if ($cleanSiteId === '') {
            throw new InvalidArgumentException('A valid website must be selected before accessing analytics.');
        }

        foreach (self::all() as $site) {
            if (($site['id'] ?? '') === $cleanSiteId) {
                return $cleanSiteId;
            }
        }

        throw new InvalidArgumentException('The selected website does not exist.');
    }

    /** Public sites can be browsed read-only by anonymous visitors (live demo). */
    public static function isPublic(?string $siteId): bool
    {
        return self::findPublic($siteId) !== null;
    }

    /** Returns the requested public site, or the first public site when no ID is given. */
    public static function findPublic(?string $siteId = null): ?array
    {
        $cleanId = $siteId === null ? null : preg_replace('/[^a-zA-Z0-9_\-]/', '', strtolower($siteId));
        foreach (self::all() as $site) {
            if (empty($site['is_public'])) {
                continue;
            }
            if ($cleanId === null || ($site['id'] ?? '') === $cleanId) {
                return $site;
            }
        }
        return null;
    }

    /** Strips tracking secrets and private configuration before exposing a site to guests. */
    public static function guestView(array $site): array
    {
        return array_diff_key($site, array_flip(['write_key', 'server_key', 'allowed_domains', 'allow_localhost', 'internal_ips', 'retention_days']));
    }

    /**
     * The key the website's own server signs its reports with (AiReads),
     * created when first asked for. Unlike the tracking key, which every page
     * shows, it must stay secret: it is only given to administrators.
     */
    public static function serverKey(string $siteId): string
    {
        $cleanId = self::requireId($siteId);
        $sites = self::all();
        $key = '';
        foreach ($sites as &$site) {
            if ($site['id'] === $cleanId) {
                $key = (string) ($site['server_key'] ?? '');
                if ($key === '') {
                    $key = $site['server_key'] = bin2hex(random_bytes(24));
                    self::save($sites);
                }
                break;
            }
        }
        return $key;
    }

    /**
     * Every website, for any account: the server key is only for administrators.
     *
     * @return list<array<string, mixed>>
     */
    public static function withoutServerKeys(): array
    {
        return array_values(array_map(static fn(array $site): array => array_diff_key($site, ['server_key' => true]), self::all()));
    }

    public static function trackingSnippet(array $site, string $scriptUrl): string
    {
        return '<script defer src="' . htmlspecialchars($scriptUrl, ENT_QUOTES) . '" data-site-id="' . htmlspecialchars($site['id'], ENT_QUOTES) . '" data-site-key="' . htmlspecialchars($site['write_key'], ENT_QUOTES) . '" data-privacy-mode="strict"></script>';
    }

    public static function create(string $siteId, string $name, string $domain = ''): array
    {
        $cleanId = preg_replace('/[^a-zA-Z0-9_\-]/', '', strtolower(trim($siteId)));
        if (empty($cleanId)) {
            throw new InvalidArgumentException("Site ID must contain only letters, numbers, hyphens or underscores.");
        }

        $sites = self::all();
        foreach ($sites as $s) {
            if ($s['id'] === $cleanId) {
                throw new RuntimeException("A website with ID '{$cleanId}' already exists.");
            }
        }

        // Create the site's storage schema in the selected connector.
        Connections::open($cleanId);

        $newSite = [
            'id' => $cleanId,
            'name' => trim($name) ?: $cleanId,
            'domain' => trim($domain),
            'allowed_domains' => array_filter([self::normalizeHost($domain)]),
            'internal_ips' => [],
            'retention_days' => self::DEFAULT_RETENTION_DAYS,
            'write_key' => bin2hex(random_bytes(24)),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ];

        $sites[] = $newSite;
        self::save($sites);

        return $newSite;
    }

    /**
     * Adds a website exported from another instance with its settings and
     * tracking key, so that its tracking tag keeps working once moved here.
     */
    public static function restore(array $site): array
    {
        $created = self::create((string) ($site['id'] ?? ''), (string) ($site['name'] ?? ''), (string) ($site['domain'] ?? ''));
        $created = self::update($created['id'], array_intersect_key($site, array_flip(['allowed_domains', 'internal_ips', 'retention_days', 'allow_localhost', 'is_public'])));

        $writeKey = (string) ($site['write_key'] ?? '');
        $serverKey = (string) ($site['server_key'] ?? '');
        $createdAt = (string) ($site['created_at'] ?? '');
        $sites = self::all();
        foreach ($sites as &$entry) {
            if ($entry['id'] === $created['id']) {
                if (preg_match('/^[A-Za-z0-9_-]{16,128}$/', $writeKey)) {
                    $entry['write_key'] = $writeKey;
                }
                if (preg_match('/^[A-Za-z0-9_-]{16,128}$/', $serverKey)) {
                    $entry['server_key'] = $serverKey;
                }
                if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $createdAt)) {
                    $entry['created_at'] = $createdAt;
                }
                $created = $entry;
            }
        }
        unset($entry);
        self::save($sites);

        return $created;
    }

    public static function update(string $siteId, array $input): array
    {
        $cleanId = self::requireId($siteId);
        $sites = self::all();
        foreach ($sites as &$site) {
            if ($site['id'] !== $cleanId) {
                continue;
            }
            if (trim((string) ($input['name'] ?? '')) !== '') {
                $site['name'] = trim((string) $input['name']);
            }
            if (array_key_exists('domain', $input)) {
                $site['domain'] = trim((string) $input['domain']);
            }
            if (array_key_exists('allowed_domains', $input)) {
                $raw = is_array($input['allowed_domains']) ? $input['allowed_domains'] : explode(',', (string) $input['allowed_domains']);
                $site['allowed_domains'] = array_values(array_unique(array_filter(array_map([self::class, 'normalizeHost'], $raw))));
            }
            if (array_key_exists('internal_ips', $input)) {
                $raw = is_array($input['internal_ips']) ? $input['internal_ips'] : preg_split('/[\s,]+/', (string) $input['internal_ips']);
                $site['internal_ips'] = array_values(array_unique(array_filter(array_map('trim', $raw))));
            }
            if (array_key_exists('retention_days', $input)) {
                $site['retention_days'] = self::clampRetention((int) $input['retention_days']);
            }
            if (array_key_exists('allow_localhost', $input)) {
                $site['allow_localhost'] = filter_var($input['allow_localhost'], FILTER_VALIDATE_BOOLEAN);
            }
            if (array_key_exists('is_public', $input)) {
                $site['is_public'] = filter_var($input['is_public'], FILTER_VALIDATE_BOOLEAN);
            }
            if (array_key_exists('demo_days', $input)) {
                $site['demo_days'] = DemoTraffic::days(['demo_days' => $input['demo_days']]);
                if ($site['demo_days'] === 0) {
                    unset($site['demo_days']);
                }
            }
            if (!empty($input['rotate_key'])) {
                $site['write_key'] = bin2hex(random_bytes(24));
            }
            self::save($sites);
            return $site;
        }
        throw new InvalidArgumentException('Website not found.');
    }

    public static function delete(string $siteId): bool
    {
        $cleanId = preg_replace('/[^a-zA-Z0-9_\-]/', '', strtolower(trim($siteId)));
        if (empty($cleanId)) {
            throw new InvalidArgumentException("Invalid site ID.");
        }

        Connections::close($cleanId);

        // A remote connector is shared by all sites: deletion removes only the
        // registry entry, never another site's analytics tables.
        if (DatabaseConfig::load()['driver'] === 'sqlite') {
            $dbFile = DataDirectory::path() . "/{$cleanId}.db";
            if (file_exists($dbFile)) {
                @unlink($dbFile);
            }
            if (file_exists("{$dbFile}-wal")) {
                @unlink("{$dbFile}-wal");
            }
            if (file_exists("{$dbFile}-shm")) {
                @unlink("{$dbFile}-shm");
            }
        }

        $sites = self::all();
        $filtered = array_values(array_filter($sites, fn($s) => $s['id'] !== $cleanId));
        self::save($filtered);
        // A website created later with the same ID must not inherit its stats API tokens.
        SiteTokens::revokeAllForSite($cleanId);
        RefusedVisit::forget($cleanId);

        return true;
    }

    /** Whether a normalized host can be a website: a domain name, an IP address or localhost. */
    public static function isHost(string $host): bool
    {
        return $host === 'localhost' || (str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false);
    }

    /** The website whose own domain is this one. */
    public static function findByHost(string $host): ?array
    {
        foreach (self::all() as $site) {
            if (self::normalizeHost((string) ($site['domain'] ?? '')) === $host) {
                return $site;
            }
        }
        return null;
    }

    /** An identifier no website uses yet: "My blog" → my_blog, then my_blog_2. */
    public static function availableId(string $name): string
    {
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_') ?: 'website';
        $taken = array_column(self::all(), 'id');
        for ($id = $base, $n = 2; in_array($id, $taken, true); $n++) {
            $id = "{$base}_{$n}";
        }
        return $id;
    }

    /** The host of a domain or URL typed by a user, such as "example.com" for "https://Example.com/blog". */
    public static function normalizeHost(string $value): string
    {
        $value = strtolower(trim($value));
        if ($value === '') {
            return '';
        }
        $parsed = parse_url(str_contains($value, '://') ? $value : '//' . $value, PHP_URL_HOST);
        $value = $parsed ?: preg_replace('#^https?://#', '', $value);
        $value = preg_replace('#/.*$#', '', (string) $value);
        return trim((string) $value, '.');
    }

    private static function path(): string
    {
        return DataDirectory::path() . '/sites.json';
    }
}
