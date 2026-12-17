<?php

declare(strict_types=1);

namespace Petitstats\Analytics\Reports;

use Petitstats\Analytics\ReportQuery;
use Petitstats\Analytics\TrafficSource;

/**
 * How visits start and end: sources, campaigns, channels, landing and exit pages,
 * each with the visits of the previous period (to tell what grows) and the money
 * the visits brought in (to tell where the paying visitors come from).
 */
final class AcquisitionReport
{
    public const REPORTS = ['sources', 'mediums', 'campaigns', 'contents', 'terms', 'channels', 'landing_pages', 'exit_pages'];

    public function __construct(
        private readonly ReportQuery $query,
        private readonly ?RevenueReport $revenue = null,
    ) {}

    /**
     * Visits per source, medium, campaign, channel, landing and exit page, most first.
     * Each visit is attributed from its first pageview (exit page: its last), and
     * counted in the period its first pageview falls in. `revenue`, `orders` and
     * `paying_sessions` cover the orders made during the period.
     *
     * @return array<string, list<array{name: string, sessions: int, previous_sessions: ?int, revenue: float, orders: int, paying_sessions: int}>>
     */
    public function get(): array
    {
        $period = $this->query->period;
        $hasPrevious = !$period->isAll();
        $since = $hasPrevious ? gmdate('Y-m-d H:i:s', $period->previousStart()) : $period->startText();
        $rows = $this->query->rows(
            "WITH pageviews AS (SELECT session_id, timestamp, id, action, ROW_NUMBER() OVER (PARTITION BY session_id ORDER BY timestamp,id) AS first_n, ROW_NUMBER() OVER (PARTITION BY session_id ORDER BY timestamp DESC,id DESC) AS last_n FROM user_activity WHERE timestamp BETWEEN :start AND :end AND json_extract(action,'$.name')='pageview'" . $this->query->condition() . ') SELECT session_id, timestamp, action, first_n, last_n FROM pageviews WHERE first_n=1 OR last_n=1',
            [':start' => $since, ':end' => $period->endText()],
        );
        $money = $this->revenue?->bySession($period->startText())['sessions'] ?? [];

        /** @var array<string, array{first: ?array<string, mixed>, current: bool, last: string}> $sessions */
        $sessions = [];
        foreach ($rows as $row) {
            $data = json_decode((string) $row['action'], true)['data'] ?? [];
            $data = is_array($data) ? $data : [];
            $id = (string) $row['session_id'];
            $session = $sessions[$id] ?? ['first' => null, 'current' => false, 'last' => '/'];
            if ((int) $row['first_n'] === 1) {
                $session['first'] = $data;
                $session['current'] = strtotime($row['timestamp'] . ' UTC') >= $period->start;
            }
            if ((int) $row['last_n'] === 1) {
                $session['last'] = (string) ($data['path'] ?? '/');
            }
            $sessions[$id] = $session;
        }

        $reports = array_fill_keys(self::REPORTS, []);
        $add = static function (string $report, string $key, bool $current, ?array $paid) use (&$reports): void {
            $key = trim($key) ?: '(not set)';
            $reports[$report][$key] ??= ['name' => $key, 'sessions' => 0, 'previous_sessions' => 0, 'revenue' => 0.0, 'orders' => 0, 'paying_sessions' => 0];
            $row = &$reports[$report][$key];
            if (!$current) {
                $row['previous_sessions']++;
                return;
            }
            $row['sessions']++;
            if ($paid) {
                $row['revenue'] += $paid['revenue'];
                $row['orders'] += $paid['orders'];
                $row['paying_sessions']++;
            }
        };
        foreach ($sessions as $id => $session) {
            if ($session['first'] === null) {
                continue;
            }
            $paid = $session['current'] ? ($money[$id] ?? null) : null;
            foreach (self::attribution($session['first']) as $report => $key) {
                $add($report, $key, $session['current'], $paid);
            }
            $add('exit_pages', $session['last'], $session['current'], $paid);
        }

        foreach ($reports as $key => $list) {
            // What the period brought first; what only came before it last, to show what faded.
            usort($list, static fn(array $a, array $b): int => [$b['sessions'], $b['previous_sessions']] <=> [$a['sessions'], $a['previous_sessions']]);
            $reports[$key] = array_map(
                static fn(array $row): array => ['revenue' => round($row['revenue'], 2), 'previous_sessions' => $hasPrevious ? $row['previous_sessions'] : null] + $row,
                array_slice($list, 0, 100),
            );
        }
        return $reports;
    }

    /**
     * Where a session comes from, read from its first pageview: one value per
     * report (sources, mediums, campaigns, contents, terms, landing_pages, channels).
     *
     * @param array<string, mixed> $data the `data` of the session's first pageview
     * @return array<string, string>
     */
    public static function attribution(array $data): array
    {
        $utm = is_array($data['utm'] ?? null) ? $data['utm'] : [];
        $source = (string) ($data['utm_source'] ?? $utm['utm_source'] ?? '');
        $medium = (string) ($data['utm_medium'] ?? $utm['utm_medium'] ?? '');
        $ref = (string) ($data['referrer'] ?? '');
        $trafficSource = TrafficSource::fromData($data);
        $channel = $medium ? ucfirst(strtolower($medium)) : ($ref ? 'Referral' : 'Direct');
        // If the source or referrer is a search engine, attribute the session to the Organic Search channel.
        if ($trafficSource['category'] === 'ai') {
            $channel = 'AI assistants';
        } elseif (preg_match('/google|bing|duckduckgo|yahoo/', $source . ' ' . $ref)) {
            $channel = 'Organic Search';
        } elseif (preg_match('/facebook|instagram|linkedin|twitter|tiktok/', $source . ' ' . $ref)) {
            $channel = 'Social';
        }
        // Webmail clients commonly appear as referrers without UTM
        // parameters. Attribute those sessions to Email rather than the
        // generic Referral channel.
        elseif (preg_match('/email|newsletter/', $medium) || preg_match('/(^|\.)(mail\.google|gmail|outlook|outlook\.office|mail\.yahoo|mail\.proton|protonmail|mail\.icloud)\./i', $ref)) {
            $channel = 'Email';
        } elseif (preg_match('/cpc|ppc|paid|display/', $medium)) {
            $channel = 'Paid';
        }
        return [
            'sources' => $trafficSource['name'],
            'mediums' => $medium ?: ($ref ? 'referral' : '(none)'),
            'campaigns' => (string) ($data['utm_campaign'] ?? $utm['utm_campaign'] ?? ''),
            'contents' => (string) ($data['utm_content'] ?? $utm['utm_content'] ?? ''),
            'terms' => (string) ($data['utm_term'] ?? $utm['utm_term'] ?? ''),
            'landing_pages' => (string) ($data['path'] ?? '/'),
            'channels' => $channel,
        ];
    }
}
