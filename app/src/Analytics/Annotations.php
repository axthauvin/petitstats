<?php

declare(strict_types=1);

namespace Petitstats\Analytics;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Petitstats\Database\DatabaseConnection;

/**
 * Notes pinned to the traffic chart of a website: a post on a social network,
 * a newsletter, a release… each with the moment it happened, an optional link
 * and a short text.
 */
final class Annotations
{
    /** Where the thing happened, which picks the icon drawn on the chart. */
    public const NETWORKS = ['linkedin', 'instagram', 'x', 'facebook', 'youtube', 'tiktok', 'bluesky', 'threads', 'reddit', 'newsletter', 'blog', 'other'];
    public const MAX_NOTE = 280;
    public const MAX_URL = 500;

    public static function ensureTable(DatabaseConnection $db): void
    {
        if ($db->isMysql()) {
            $db->exec("CREATE TABLE IF NOT EXISTS annotations (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, occurred_at DATETIME NOT NULL, network VARCHAR(20) NOT NULL DEFAULT 'other', url VARCHAR(500) NULL, note VARCHAR(1200) NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_annotations_occurred (occurred_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            return;
        }
        $db->exec("CREATE TABLE IF NOT EXISTS annotations (id INTEGER PRIMARY KEY AUTOINCREMENT, occurred_at DATETIME NOT NULL, network TEXT NOT NULL DEFAULT 'other', url TEXT, note TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
        $db->exec('CREATE INDEX IF NOT EXISTS idx_annotations_occurred ON annotations(occurred_at)');
    }

    /**
     * Every note of the website, oldest first.
     *
     * @return list<array{id: int, occurred_at: string, timestamp: int, network: string, url: string, note: string}>
     */
    public static function all(DatabaseConnection $db): array
    {
        self::ensureTable($db);
        $notes = [];
        $result = $db->query('SELECT id, occurred_at, network, url, note FROM annotations ORDER BY occurred_at, id');
        while ($result !== false && ($row = $result->fetchArray(SQLITE3_ASSOC)) !== false) {
            $occurredAt = (string) $row['occurred_at'];
            $notes[] = [
                'id' => (int) $row['id'],
                'occurred_at' => $occurredAt,
                'timestamp' => (int) strtotime($occurredAt . ' UTC'),
                'network' => in_array($row['network'], self::NETWORKS, true) ? (string) $row['network'] : 'other',
                'url' => (string) ($row['url'] ?? ''),
                'note' => (string) ($row['note'] ?? ''),
            ];
        }
        return $notes;
    }

    /**
     * Creates a note, or replaces the one with this ID, and returns its ID.
     *
     * @param string $occurredAt UTC date and time, "Y-m-d H:i:s" or "Y-m-d H:i"
     */
    public static function save(DatabaseConnection $db, ?int $id, string $occurredAt, string $network, string $url, string $note): int
    {
        $when = self::cleanDate($occurredAt);
        $url = self::cleanUrl($url);
        $note = trim(str_replace("\r\n", "\n", $note));
        if (mb_strlen($note) > self::MAX_NOTE) {
            throw new InvalidArgumentException('Keep the note under ' . self::MAX_NOTE . ' characters.');
        }
        if ($url === '' && $note === '') {
            throw new InvalidArgumentException('Add a link or a short note.');
        }
        $network = in_array($network, self::NETWORKS, true) ? $network : 'other';

        self::ensureTable($db);
        if ($id) {
            $st = $db->prepare('UPDATE annotations SET occurred_at=:at, network=:network, url=:url, note=:note WHERE id=:id');
            $st->bindValue(':id', $id, SQLITE3_INTEGER);
        } else {
            $st = $db->prepare('INSERT INTO annotations (occurred_at, network, url, note) VALUES (:at, :network, :url, :note)');
        }
        $st->bindValue(':at', $when, SQLITE3_TEXT);
        $st->bindValue(':network', $network, SQLITE3_TEXT);
        $st->bindValue(':url', $url === '' ? null : $url, $url === '' ? SQLITE3_NULL : SQLITE3_TEXT);
        $st->bindValue(':note', $note === '' ? null : $note, $note === '' ? SQLITE3_NULL : SQLITE3_TEXT);
        $st->execute();
        return $id ?: $db->lastInsertRowID();
    }

    public static function delete(DatabaseConnection $db, int $id): void
    {
        self::ensureTable($db);
        $st = $db->prepare('DELETE FROM annotations WHERE id=:id');
        $st->bindValue(':id', $id, SQLITE3_INTEGER);
        $st->execute();
    }

    private static function cleanDate(string $value): string
    {
        $value = trim($value);
        $utc = new DateTimeZone('UTC');
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value, $utc);
            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d H:i:s');
            }
        }
        throw new InvalidArgumentException('Choose when it happened.');
    }

    /** An http(s) link, or an empty string. */
    private static function cleanUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (!preg_match('~^https?://~i', $url)) {
            $url = 'https://' . $url;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (mb_strlen($url) > self::MAX_URL || filter_var($url, FILTER_VALIDATE_URL) === false || !is_string($host) || !str_contains($host, '.')) {
            throw new InvalidArgumentException('This link does not look right.');
        }
        return $url;
    }
}
