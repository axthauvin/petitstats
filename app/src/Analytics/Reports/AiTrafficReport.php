<?php

declare(strict_types=1);

namespace Petitstats\Analytics\Reports;

use Petitstats\Analytics\ReportQuery;
use Petitstats\Analytics\TrafficSource;
use Petitstats\Tracking\AiAgents;

/**
 * What AI does with a website: the pages assistants open to answer someone,
 * the visits they send back, and the pages crawlers collect.
 *
 * Reads are reported by the website's server (AiReads), and visits come from
 * the tracking script. Impostors, whose address is not the operator's, are
 * only counted apart.
 *
 * The report can be narrowed to one AI, to one page, or both. The list of
 * assistants then keeps them all, and the list of pages too, so that another
 * one can be picked.
 */
final class AiTrafficReport
{
    private const MAX_PAGES = 100;
    private const LATEST = 20;

    /** @param string $agent name of an AI, such as "ChatGPT", or '' for all of them */
    public function __construct(
        private readonly ReportQuery $query,
        private readonly string $agent = '',
        private readonly string $page = '',
    ) {}

    /**
     * `connected` tells whether the website's server ever reported a robot.
     *
     * @return array{connected: bool, agent: string, page: string, summary: array<string, mixed>, timeseries: list<array<string, mixed>>, assistants: list<array<string, mixed>>, pages: list<array<string, mixed>>, crawlers: list<array<string, mixed>>, latest: list<array<string, mixed>>}
     */
    public function get(): array
    {
        $period = $this->query->period;
        $slots = $this->slots();
        $hits = [...$this->reads(), ...$this->visits()];
        $current = array_values(array_filter($hits, static fn(array $hit): bool => $hit['time'] >= $period->start));
        $previous = $period->isAll() ? null : array_values(array_filter($hits, static fn(array $hit): bool => $hit['time'] < $period->start));

        $ofPage = fn(array $hit): bool => $this->page === '' || $hit['path'] === $this->page;
        $ofAgent = fn(array $hit): bool => $this->agent === '' || $hit['name'] === $this->agent;
        $selected = static fn(array $hit): bool => $ofPage($hit) && $ofAgent($hit);

        return [
            'connected' => (bool) $this->query->db->querySingle('SELECT MAX(id) FROM ai_reads'),
            'agent' => $this->agent,
            'page' => $this->page,
            'summary' => self::totals(array_filter($current, $selected)) + [
                'impostors' => $this->impostors(),
                'previous' => $previous === null ? null : self::totals(array_filter($previous, $selected)),
            ],
            'timeseries' => self::timeseries($slots, array_filter($current, $selected)),
            'assistants' => self::robots(['reads', 'visits'], $slots, array_filter($current, $ofPage), $previous === null ? null : array_filter($previous, $ofPage)),
            'pages' => self::pages(array_filter($current, $ofAgent)),
            'crawlers' => self::robots(['crawled'], $slots, array_filter($current, $ofPage), $previous === null ? null : array_filter($previous, $ofPage)),
            'latest' => $this->latest(),
        ];
    }

    /** Start of the previous period, or of this one when there is nothing before it. */
    private function since(): string
    {
        $period = $this->query->period;
        return $period->isAll() ? $period->startText() : gmdate('Y-m-d H:i:s', $period->previousStart());
    }

    /**
     * Genuine reads since the start of the previous period, by hour, robot and page.
     *
     * @return list<array{type: string, time: int, name: string, domain: string, path: string, count: int, unverified: int}>
     */
    private function reads(): array
    {
        $rows = $this->query->rows(
            "SELECT strftime('%Y-%m-%d %H:00:00', timestamp) AS hour, agent, kind, path, COUNT(*) AS count, SUM(CASE WHEN verified IS NULL THEN 1 ELSE 0 END) AS unverified FROM ai_reads WHERE timestamp BETWEEN :start AND :end AND COALESCE(verified, 1) = 1 GROUP BY hour, agent, kind, path",
            [':start' => $this->since(), ':end' => $this->query->period->endText()],
        );
        return array_map(static function (array $row): array {
            $agent = AiAgents::find((string) $row['agent']);
            return [
                'type' => $row['kind'] === AiAgents::ANSWER ? 'reads' : 'crawled',
                'time' => (int) strtotime($row['hour'] . ' UTC'),
                'name' => $agent['name'],
                'domain' => $agent['domain'],
                'path' => (string) $row['path'],
                'count' => (int) $row['count'],
                'unverified' => (int) $row['unverified'],
            ];
        }, $rows);
    }

    /**
     * Visits sent by AI assistants since the start of the previous period,
     * attributed from their first pageview like the Acquisition page does.
     *
     * @return list<array{type: string, time: int, name: string, domain: string, path: string, count: int, unverified: int}>
     */
    private function visits(): array
    {
        $rows = $this->query->rows(
            "WITH pageviews AS (SELECT timestamp, action, ROW_NUMBER() OVER (PARTITION BY session_id ORDER BY timestamp, id) AS n FROM user_activity WHERE timestamp BETWEEN :start AND :end AND json_extract(action, '$.name') = 'pageview') SELECT timestamp, action FROM pageviews WHERE n = 1",
            [':start' => $this->since(), ':end' => $this->query->period->endText()],
        );
        $visits = [];
        foreach ($rows as $row) {
            $data = json_decode((string) $row['action'], true)['data'] ?? [];
            $data = is_array($data) ? $data : [];
            $source = TrafficSource::fromData($data);
            if ($source['category'] === 'ai') {
                $visits[] = [
                    'type' => 'visits',
                    'time' => (int) strtotime($row['timestamp'] . ' UTC'),
                    'name' => $source['name'],
                    'domain' => (string) $source['domain'],
                    'path' => (string) ($data['path'] ?? '/'),
                    'count' => 1,
                    'unverified' => 0,
                ];
            }
        }
        return $visits;
    }

    private function impostors(): int
    {
        $period = $this->query->period;
        $rows = $this->query->rows('SELECT COUNT(*) AS count FROM ai_reads WHERE timestamp BETWEEN :start AND :end AND verified = 0', [':start' => $period->startText(), ':end' => $period->endText()]);
        return (int) ($rows[0]['count'] ?? 0);
    }

    /**
     * @param array<array<string, mixed>> $hits
     * @return array{reads: int, pages_read: int, visits: int, crawled: int}
     */
    private static function totals(array $hits): array
    {
        $totals = ['reads' => 0, 'pages_read' => 0, 'visits' => 0, 'crawled' => 0];
        $pages = [];
        foreach ($hits as $hit) {
            $totals[$hit['type']] += $hit['count'];
            if ($hit['type'] === 'reads') {
                $pages[$hit['path']] = true;
            }
        }
        $totals['pages_read'] = count($pages);
        return $totals;
    }

    /** @return list<array<string, mixed>> the slots of the overview's chart, without its figures */
    private function slots(): array
    {
        return array_map(
            static fn(array $slot): array => array_intersect_key($slot, array_flip(['timestamp', 'interval_hours', 'label', 'date_label', 'full_label'])),
            (new TimeseriesReport($this->query))->get(),
        );
    }

    /**
     * The position of the slot a moment falls in. An hour of reads can start
     * just before the first one, which holds most of it.
     *
     * @param list<array<string, mixed>> $slots
     */
    private static function slotOf(array $slots, int $time): int
    {
        for ($i = count($slots) - 1; $i > 0; $i--) {
            if ($slots[$i]['timestamp'] <= $time) {
                return $i;
            }
        }
        return 0;
    }

    /**
     * Reads and visits over time, in total and `by` AI.
     *
     * @param list<array<string, mixed>> $slots
     * @param array<array<string, mixed>> $hits
     * @return list<array<string, mixed>>
     */
    private static function timeseries(array $slots, array $hits): array
    {
        $slots = array_map(static fn(array $slot): array => $slot + ['reads' => 0, 'visits' => 0, 'by' => []], $slots);
        foreach ($hits as $hit) {
            if ($hit['type'] === 'crawled') {
                continue;
            }
            $i = self::slotOf($slots, $hit['time']);
            $slots[$i][$hit['type']] += $hit['count'];
            $slots[$i]['by'][$hit['name']] ??= ['reads' => 0, 'visits' => 0];
            $slots[$i]['by'][$hit['name']][$hit['type']] += $hit['count'];
        }
        // An object in JSON, even when it is empty.
        return array_map(static fn(array $slot): array => ['by' => (object) $slot['by']] + $slot, $slots);
    }

    /**
     * Each AI with its figures of these types, those of the previous period,
     * and its `trend` over the slots of the chart (of the first type, or of the
     * next one when there is none). `verified` is false when some reads could
     * not be checked.
     *
     * @param list<string> $types
     * @param list<array<string, mixed>> $slots
     * @param array<array<string, mixed>> $hits
     * @param array<array<string, mixed>>|null $previous
     * @return list<array<string, mixed>>
     */
    private static function robots(array $types, array $slots, array $hits, ?array $previous): array
    {
        $robots = $unverified = [];
        foreach ($hits as $hit) {
            if (!in_array($hit['type'], $types, true)) {
                continue;
            }
            $robots[$hit['name']] ??= ['name' => $hit['name'], 'domain' => $hit['domain'], 'previous' => $previous === null ? null : array_fill_keys($types, 0), 'trends' => array_fill_keys($types, array_fill(0, count($slots), 0))] + array_fill_keys($types, 0);
            $robot = &$robots[$hit['name']];
            $robot[$hit['type']] += $hit['count'];
            $unverified[$hit['name']] = ($unverified[$hit['name']] ?? 0) + $hit['unverified'];
            $robot['trends'][$hit['type']][self::slotOf($slots, $hit['time'])] += $hit['count'];
            unset($robot);
        }
        foreach ($previous ?? [] as $hit) {
            if (isset($robots[$hit['name']]) && in_array($hit['type'], $types, true)) {
                $robots[$hit['name']]['previous'][$hit['type']] += $hit['count'];
            }
        }
        $order = static fn(array $robot): array => array_map(static fn(string $type): int => $robot[$type], $types);
        usort($robots, static fn(array $a, array $b): int => $order($b) <=> $order($a));

        return array_map(static function (array $robot) use ($types, $unverified): array {
            $shown = $types[0];
            foreach ($types as $type) {
                if ($robot[$type] > 0) {
                    $shown = $type;
                    break;
                }
            }
            $trend = $robot['trends'][$shown];
            unset($robot['trends']);
            return $robot + ['verified' => $unverified[$robot['name']] === 0, 'trend' => $trend];
        }, $robots);
    }

    /**
     * Pages read to answer someone, or that visitors sent by an AI landed on,
     * with the reads of each AI in `by`.
     *
     * @param array<array<string, mixed>> $hits
     * @return list<array{path: string, reads: int, visits: int, by: object}>
     */
    private static function pages(array $hits): array
    {
        $pages = [];
        foreach ($hits as $hit) {
            if ($hit['type'] === 'crawled') {
                continue;
            }
            $pages[$hit['path']] ??= ['path' => $hit['path'], 'reads' => 0, 'visits' => 0, 'by' => []];
            $pages[$hit['path']][$hit['type']] += $hit['count'];
            if ($hit['type'] === 'reads') {
                $pages[$hit['path']]['by'][$hit['name']] = ($pages[$hit['path']]['by'][$hit['name']] ?? 0) + $hit['count'];
            }
        }
        usort($pages, static fn(array $a, array $b): int => [$b['reads'], $b['visits']] <=> [$a['reads'], $a['visits']]);
        return array_map(static fn(array $page): array => ['by' => (object) $page['by']] + $page, array_slice($pages, 0, self::MAX_PAGES));
    }

    /**
     * The last pages opened by an assistant.
     *
     * @return list<array{timestamp: string, name: string, domain: string, path: string, verified: bool}>
     */
    private function latest(): array
    {
        $period = $this->query->period;
        $where = '';
        $params = [':start' => $period->startText(), ':end' => $period->endText()];
        if ($this->page !== '') {
            $where .= ' AND path = :page';
            $params[':page'] = $this->page;
        }
        if ($this->agent !== '') {
            $names = [];
            foreach (AiAgents::idsOf($this->agent) as $i => $id) {
                $names[] = ":agent{$i}";
                $params[":agent{$i}"] = $id;
            }
            $where .= $names === [] ? ' AND 1 = 0' : ' AND agent IN (' . implode(', ', $names) . ')';
        }
        return array_map(static function (array $row): array {
            $agent = AiAgents::find((string) $row['agent']);
            return ['timestamp' => (string) $row['timestamp'], 'name' => $agent['name'], 'domain' => $agent['domain'], 'path' => (string) $row['path'], 'verified' => $row['verified'] !== null];
        }, $this->query->rows("SELECT timestamp, agent, path, verified FROM ai_reads WHERE timestamp BETWEEN :start AND :end AND kind = 'answer' AND COALESCE(verified, 1) = 1{$where} ORDER BY timestamp DESC, id DESC LIMIT " . self::LATEST, $params));
    }
}
