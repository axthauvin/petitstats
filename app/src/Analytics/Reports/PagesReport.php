<?php

declare(strict_types=1);

namespace Petitstats\Analytics\Reports;

use Petitstats\Analytics\ReportQuery;
use Petitstats\Database\DatabaseConnection;

/** Most viewed pages. */
final class PagesReport
{
    public function __construct(
        private readonly ReportQuery $query,
        private readonly SummaryReport $summary,
    ) {}

    /**
     * Every page the website ever recorded, by path.
     *
     * @return list<string>
     */
    public function recorded(): array
    {
        $pages = array_column($this->query->rows("SELECT DISTINCT COALESCE(json_extract(action, '$.data.path'), '/') AS path FROM user_activity WHERE json_extract(action, '$.name') = 'pageview'"), 'path');
        $pages = array_values(array_unique(array_map(static fn(mixed $path): string => (string) $path ?: '/', $pages)));
        sort($pages, SORT_STRING);
        return $pages;
    }

    /**
     * Most viewed pages, with their share of all pageviews. `$search` keeps the
     * pages whose path contains it (case-insensitive).
     */
    public function top(int $limit = 100, ?string $search = null): array
    {
        $totalPageviews = $this->summary->get()['pageviews'];
        [$searchSql, $searchParams] = ReportQuery::search("COALESCE(json_extract(action, '$.data.path'), '/')", $search);
        $rows = $this->query->periodRows("
            SELECT
                COALESCE(json_extract(action, '$.data.path'), '/') as path,
                COUNT(*) as views,
                COUNT(DISTINCT COALESCE(visitor_id, session_id)) as visitors
            FROM user_activity
            WHERE timestamp >= :start_date AND timestamp <= :end_date
              AND json_extract(action, '$.name') = 'pageview'
              {$searchSql}
              {$this->query->condition()}
            GROUP BY path
            ORDER BY views DESC
            LIMIT 100
        ", $searchParams);
        $rows = array_slice($rows, 0, $limit);
        $titles = self::titles(
            $this->query->db,
            array_map(static fn(array $row): string => (string) ($row['path'] ?: '/'), $rows),
            $this->query->period->startText(),
            $this->query->period->endText(),
            $this->query->condition(),
        );
        $pages = [];
        foreach ($rows as $row) {
            $path = (string) ($row['path'] ?: '/');
            $views = (int) $row['views'];
            $pages[] = [
                'path' => $path,
                'title' => $titles[$path] ?? $path,
                'views' => $views,
                'visitors' => (int) $row['visitors'],
                'percentage' => $totalPageviews > 0 ? round(($views / $totalPageviews) * 100, 1) : 0,
            ];
        }
        return $pages;
    }

    /**
     * The title each of `$paths` was most often viewed with, the latest one on
     * a tie. Not MAX(): trackers used to send the title of the page just left
     * when a single page app changed page, and MAX() showed that wrong title as
     * soon as it sorted after the right one.
     *
     * @param list<string> $paths
     * @param string $condition SQL fragment (starting with " AND ") such as ReportQuery::condition()
     * @return array<string, string> title by path, for the paths seen with one
     */
    public static function titles(DatabaseConnection $db, array $paths, string $startDate, string $endDate, string $condition = ''): array
    {
        $paths = array_values(array_unique($paths));
        if ($paths === []) {
            return [];
        }
        $params = [':start_date' => $startDate, ':end_date' => $endDate];
        foreach ($paths as $i => $path) {
            $params[":path_{$i}"] = $path;
        }
        $in = implode(', ', array_slice(array_keys($params), 2));
        $stmt = $db->prepare("
            SELECT
                COALESCE(json_extract(action, '$.data.path'), '/') as path,
                json_extract(action, '$.data.title') as title,
                COUNT(*) as views,
                MAX(timestamp) as last_seen
            FROM user_activity
            WHERE timestamp >= :start_date AND timestamp <= :end_date
              AND json_extract(action, '$.name') = 'pageview'
              AND COALESCE(json_extract(action, '$.data.path'), '/') IN ({$in})
              AND json_extract(action, '$.data.title') <> ''
              {$condition}
            GROUP BY path, title
        ");
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value, SQLITE3_TEXT);
        }
        $result = $stmt->execute();
        $best = [];
        while ($result && ($row = $result->fetchArray(SQLITE3_ASSOC))) {
            $path = (string) $row['path'];
            $rank = [(int) $row['views'], (string) $row['last_seen']];
            if (!isset($best[$path]) || $rank > $best[$path]['rank']) {
                $best[$path] = ['title' => (string) $row['title'], 'rank' => $rank];
            }
        }
        return array_map(static fn(array $choice): string => $choice['title'], $best);
    }
}
