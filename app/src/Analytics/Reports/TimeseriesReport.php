<?php

declare(strict_types=1);

namespace Petitstats\Analytics\Reports;

use Petitstats\Analytics\ReportQuery;

/** Traffic over time, for the dashboard chart. */
final class TimeseriesReport
{
    /** @param bool $daily one slot per day whatever the length of a custom period, instead of hours or weeks */
    public function __construct(private readonly ReportQuery $query, private readonly bool $daily = false) {}

    /** Traffic per hour, day or week (depending on the period length), with empty slots filled in. */
    public function get(): array
    {
        $range = $this->query->period->range;
        $now = $this->query->period->now;
        $startUnix = $this->query->period->start;
        $endUnix = $this->query->period->end;
        $intervalHours = 24;
        $stepSeconds = 86400;
        $slotFormat = '%Y-%m-%d';
        $effectiveStart = strtotime('6 days ago midnight UTC', $now);
        $endStep = strtotime('today midnight UTC', $now);

        if ($range === 'today' || $range === '24h') {
            $intervalHours = 1;
            $stepSeconds = 3600;
            $effectiveStart = ($range === 'today') ? strtotime('today midnight UTC', $now) : floor(($now - 86400) / 3600) * 3600;
            $endStep = floor($now / 3600) * 3600;
            $slotFormat = '%Y-%m-%d %H:00:00';
        } elseif ($range === '30d') {
            $effectiveStart = strtotime('29 days ago midnight UTC', $now);
        } elseif ($range === '90d') {
            $effectiveStart = strtotime('89 days ago midnight UTC', $now);
        } elseif ($range === '6m' || $range === '180d') {
            $effectiveStart = strtotime('179 days ago midnight UTC', $now);
        } elseif ($range === 'custom') {
            $effectiveStart = strtotime(gmdate('Y-m-d', $startUnix) . ' 00:00:00 UTC');
            $endStep = strtotime(gmdate('Y-m-d', $endUnix) . ' 00:00:00 UTC');
            $spanDays = max(1, (int) round(($endStep - $effectiveStart) / 86400));
            if ($this->daily) {
                $intervalHours = 24;
            } elseif ($spanDays <= 2) {
                $intervalHours = 1;
                $stepSeconds = 3600;
                $effectiveStart = floor($startUnix / 3600) * 3600;
                $endStep = floor($endUnix / 3600) * 3600;
                $slotFormat = '%Y-%m-%d %H:00:00';
            } elseif ($spanDays > 365) {
                // Long range > 1 year: group weekly
                $intervalHours = 168;
                $stepSeconds = 7 * 86400;
            }
        } elseif ($range === 'all') {
            $minDbTime = $this->query->db->querySingle('SELECT MIN(timestamp) FROM user_activity WHERE timestamp IS NOT NULL' . $this->query->condition());
            $maxDbTime = $this->query->db->querySingle('SELECT MAX(timestamp) FROM user_activity WHERE timestamp IS NOT NULL' . $this->query->condition());

            if ($minDbTime) {
                $effectiveStart = strtotime(substr((string) $minDbTime, 0, 10) . ' 00:00:00 UTC');
                $maxDbUnix = strtotime(substr((string) $maxDbTime, 0, 10) . ' 00:00:00 UTC');
                $endStep = max(strtotime('today midnight UTC', $now), $maxDbUnix);

                $spanDays = max(1, (int) round(($endStep - $effectiveStart) / 86400));
                if ($spanDays <= 2) {
                    $intervalHours = 1;
                    $stepSeconds = 3600;
                    $endStep = floor($now / 3600) * 3600;
                    $slotFormat = '%Y-%m-%d %H:00:00';
                } elseif ($spanDays > 730) {
                    // For long historical data (> 2 years), group weekly
                    $intervalHours = 168;
                    $stepSeconds = 7 * 86400;
                }
            }
        }

        // The chart ends with the slot under way: later ones have no traffic yet.
        if ($endStep > $now) {
            $endStep = $effectiveStart + max(0, floor(($now - $effectiveStart) / $stepSeconds)) * $stepSeconds;
        }

        $slotMap = [];
        foreach ($this->query->periodRows("
            SELECT
                strftime('{$slotFormat}', timestamp) as slot,
                SUM(CASE WHEN json_extract(action, '$.name') = 'pageview' THEN 1 ELSE 0 END) as views,
                COUNT(DISTINCT session_id) as sessions,
                COUNT(DISTINCT COALESCE(visitor_id, session_id)) as visitors,
                SUM(CASE WHEN json_extract(action, '$.name') != 'pageview' THEN 1 ELSE 0 END) as events,
                COUNT(*) as total_actions
            FROM user_activity
            WHERE timestamp >= :start_date AND timestamp <= :end_date {$this->query->condition()}
            GROUP BY slot
            ORDER BY slot ASC
        ") as $r) {
            $slotMap[$r['slot']] = [
                'views' => (int) $r['views'],
                'sessions' => (int) $r['sessions'],
                'visitors' => (int) $r['visitors'],
                'events' => (int) $r['events'],
                'returning_visitors' => 0,
            ];
        }
        foreach ($this->returningVisitors($slotFormat) as $slot => $returning) {
            if (isset($slotMap[$slot])) {
                $slotMap[$slot]['returning_visitors'] = $returning;
            }
        }

        // Build timeline sequence
        $spanDays = max(1, (int) round(($endStep - $effectiveStart) / 86400));
        $timeseries = [];
        $currStep = $effectiveStart;

        while ($currStep <= $endStep) {
            $views = 0;
            $sessions = 0;
            $visitors = 0;
            $events = 0;
            $returning = 0;

            if ($intervalHours === 1) {
                $subKey = gmdate('Y-m-d H:00:00', (int) $currStep);
                if (isset($slotMap[$subKey])) {
                    $views = $slotMap[$subKey]['views'];
                    $sessions = $slotMap[$subKey]['sessions'];
                    $visitors = $slotMap[$subKey]['visitors'];
                    $events = $slotMap[$subKey]['events'];
                    $returning = $slotMap[$subKey]['returning_visitors'];
                }
            } elseif ($intervalHours === 24) {
                $dayKey = gmdate('Y-m-d', (int) $currStep);
                if (isset($slotMap[$dayKey])) {
                    $views = $slotMap[$dayKey]['views'];
                    $sessions = $slotMap[$dayKey]['sessions'];
                    $visitors = $slotMap[$dayKey]['visitors'];
                    $events = $slotMap[$dayKey]['events'];
                    $returning = $slotMap[$dayKey]['returning_visitors'];
                }
            } else {
                // Multi-day interval (e.g. weekly)
                $intervalDays = (int) ($intervalHours / 24);
                for ($sub = 0; $sub < $intervalDays; $sub++) {
                    $dayKey = gmdate('Y-m-d', (int) ($currStep + $sub * 86400));
                    if (isset($slotMap[$dayKey])) {
                        $views += $slotMap[$dayKey]['views'];
                        $sessions += $slotMap[$dayKey]['sessions'];
                        $visitors += $slotMap[$dayKey]['visitors'];
                        $events += $slotMap[$dayKey]['events'];
                        $returning += $slotMap[$dayKey]['returning_visitors'];
                    }
                }
            }

            $timeseries[] = [
                'timestamp' => $currStep,
                'interval_hours' => $intervalHours,
                ...self::labels((int) $currStep, $intervalHours, $range, $spanDays),
                'pageviews' => $views,
                'sessions' => $sessions,
                'visitors' => $visitors,
                'events' => $events,
                'returning_visitors' => $returning,
            ];

            $currStep += $stepSeconds;
        }
        return self::withForecast($timeseries, $now, $stepSeconds, static fn(int $timestamp): array => self::labels($timestamp, $intervalHours, $range, $spanDays));
    }

    /**
     * Visitors of each slot who had come before, in an earlier visit: the
     * visit they made in the slot is not their first. Visitors are recognised
     * for a month at most (see SummaryReport), so earlier visits are looked
     * for in the month before the period.
     *
     * @return array<string, int> returning visitors by slot key
     */
    private function returningVisitors(string $slotFormat): array
    {
        $historyStart = gmdate('Y-m-d H:i:s', $this->query->period->start - 31 * 86400);
        $returning = [];
        foreach ($this->query->periodRows("
            WITH visits AS (
                SELECT visitor_id, session_id, MIN(timestamp) AS started
                FROM user_activity
                WHERE visitor_id IS NOT NULL AND timestamp >= :history_start AND timestamp <= :end_date {$this->query->condition()}
                GROUP BY visitor_id, session_id
            ),
            later_visits AS (
                SELECT v.session_id FROM visits v
                JOIN (SELECT visitor_id, MIN(started) AS first_seen FROM visits GROUP BY visitor_id) f ON f.visitor_id = v.visitor_id
                WHERE v.started > f.first_seen
            )
            SELECT strftime('{$slotFormat}', timestamp) AS slot, COUNT(DISTINCT visitor_id) AS returning_visitors
            FROM user_activity
            WHERE timestamp >= :start_date AND timestamp <= :end_date
              AND session_id IN (SELECT session_id FROM later_visits) {$this->query->condition()}
            GROUP BY slot
        ", [':history_start' => $historyStart]) as $row) {
            $returning[(string) $row['slot']] = (int) $row['returning_visitors'];
        }
        return $returning;
    }

    /** @return array{label: string, date_label: string, full_label: string} */
    private static function labels(int $timestamp, int $intervalHours, string $range, int $spanDays): array
    {
        if ($intervalHours === 1) {
            return ['label' => gmdate('h A', $timestamp), 'date_label' => gmdate('M d, Y', $timestamp), 'full_label' => gmdate('l, F j, Y \a\t h:i A', $timestamp)];
        }
        if ($intervalHours === 24) {
            $label = match (true) {
                $range === '7d' => gmdate('D, j M', $timestamp),
                $range === '30d' || $spanDays <= 180 => gmdate('M d', $timestamp),
                default => gmdate('M y', $timestamp),
            };
            return ['label' => $label, 'date_label' => gmdate('M d, Y', $timestamp), 'full_label' => gmdate('l, F j, Y', $timestamp)];
        }
        return ['label' => gmdate('M d', $timestamp), 'date_label' => gmdate('M d, Y', $timestamp), 'full_label' => 'Week of ' . gmdate('l, F j, Y', $timestamp)];
    }

    /** Slots before the one under way that set the pace for the rest of it: 3 hours, 7 days or 4 weeks. */
    private const FORECAST_FROM = [3600 => 3, 86400 => 7, 604800 => 4];

    /**
     * Marks the slot under way, which keeps its real counts, and forecasts the
     * next one (`next`), which has not started, as a repeat of the slot under
     * way: its count so far, plus the rest of it at the pace of the slots before.
     * Early in the slot, the forecast leans on the previous slots, and later on
     * the slot under way, so it follows a rise or a fall instead of lagging it.
     *
     * @param callable(int): array{label: string, date_label: string, full_label: string} $labels
     */
    private static function withForecast(array $timeseries, int $now, int $stepSeconds, callable $labels): array
    {
        $last = count($timeseries) - 1;
        if ($last < 1) {
            return $timeseries;
        }
        $start = (int) $timeseries[$last]['timestamp'];
        if ($now < $start || $now >= $start + $stepSeconds) {
            return $timeseries;
        }

        $progress = ($now - $start) / $stepSeconds;
        $count = self::FORECAST_FROM[$stepSeconds] ?? 3;
        $previous = array_slice($timeseries, max(0, $last - $count), min($last, $count));
        $next = ['timestamp' => $start + $stepSeconds, 'interval_hours' => $timeseries[$last]['interval_hours'], ...$labels($start + $stepSeconds)];
        foreach (['pageviews', 'sessions', 'visitors', 'events'] as $metric) {
            $current = (int) $timeseries[$last][$metric];
            $pace = array_sum(array_column($previous, $metric)) / count($previous);
            $next[$metric] = (int) round($current + (1 - $progress) * $pace);
        }
        $next['forecast_from'] = count($previous);

        $timeseries[$last] += ['in_progress' => true, 'progress' => round($progress, 3), 'next' => $next];
        return $timeseries;
    }
}
