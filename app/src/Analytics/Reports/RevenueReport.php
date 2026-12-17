<?php

declare(strict_types=1);

namespace Petitstats\Analytics\Reports;

use Petitstats\Analytics\ReportQuery;
use Petitstats\Analytics\TrafficSource;

/**
 * Money brought in by the events sent with
 * `petitstats.revenue("purchase", 49.9, { currency: "EUR", order_id: "1042" })`,
 * which store the amount as `_ml_revenue`. A plain `revenue` property is not money.
 */
final class RevenueReport
{
    /** Breakdowns read from the session's first pageview, see AcquisitionReport::attribution(). */
    private const ATTRIBUTED = ['channels', 'sources', 'campaigns', 'landing_pages'];

    public function __construct(
        private readonly ReportQuery $query,
        private readonly SummaryReport $summary,
    ) {}

    /**
     * Totals (with the previous period), trend, breakdowns and latest orders.
     *
     * Amounts are only added up in one currency: the one of most orders.
     * Orders without a currency count in it, orders in another one are only
     * listed in `other_currencies`. An `order_id` is counted once.
     */
    public function get(): array
    {
        $period = $this->query->period;
        $hasPrevious = !$period->isAll();
        $orders = $this->orders($hasPrevious ? gmdate('Y-m-d H:i:s', $period->previousStart()) : $period->startText());

        [$currency, $byCurrency, $orders] = self::inMainCurrency($orders, $period->start);
        $current = array_values(array_filter($orders, static fn(array $order): bool => $order['time'] >= $period->start));
        $previous = array_values(array_filter($orders, static fn(array $order): bool => $order['time'] < $period->start));

        $summary = $this->summary->get();
        return [
            'currency' => $currency !== '' ? $currency : null,
            'other_currencies' => array_map(
                static fn(string $code, int $count): array => ['currency' => $code, 'orders' => $count],
                array_keys(array_slice($byCurrency, 1, null, true)),
                array_values(array_slice($byCurrency, 1, null, true)),
            ),
            'summary' => self::totals($current, $summary['visitors']) + [
                'previous' => $hasPrevious ? self::totals($previous, (int) ($summary['previous']['visitors'] ?? 0)) : null,
            ],
            'timeseries' => $this->timeseries($current),
            'breakdowns' => $this->breakdowns($current) + $this->checkout($current),
            'customers' => $this->customers($current),
            'latest' => array_map(
                static fn(array $order): array => [
                    'id' => $order['id'],
                    'timestamp' => gmdate('Y-m-d H:i:s', $order['time']),
                    'event' => $order['event'],
                    'revenue' => $order['revenue'],
                    'order_id' => $order['order_id'],
                    'path' => $order['path'],
                    'country_code' => $order['country_code'],
                    'session_id' => $order['session_id'],
                ],
                array_slice(array_reverse($current), 0, 10),
            ),
        ];
    }

    /**
     * Revenue to set beside the traffic of the overview: per slot of its chart,
     * per traffic source (as ReferrersReport names them) and per country.
     * Null when no order was made in the period.
     *
     * @param list<array{timestamp: int|float}> $slots the slots of TimeseriesReport::get(), oldest first
     * @return ?array{currency: ?string, revenue: float, orders: int, buyers: int, slots: list<array{revenue: float, orders: int, buyers: int}>, sources: list<array{id: string, revenue: float, orders: int, sessions: int}>, countries: list<array{name: string, revenue: float, orders: int, buyers: int}>}
     */
    public function overview(array $slots): ?array
    {
        [$currency, , $orders] = self::inMainCurrency($this->orders($this->query->period->startText()), $this->query->period->start);
        if (!$orders) {
            return null;
        }

        $bySlot = array_fill(0, count($slots), ['revenue' => 0.0, 'orders' => 0, 'buyers' => []]);
        $index = count($slots) - 1;
        foreach (array_reverse($orders) as $order) {
            while ($index > 0 && $slots[$index]['timestamp'] > $order['time']) {
                $index--;
            }
            if ($index >= 0 && $slots[$index]['timestamp'] <= $order['time']) {
                $bySlot[$index]['revenue'] += $order['revenue'];
                $bySlot[$index]['orders']++;
                $bySlot[$index]['buyers'][$order['visitor']] = true;
            }
        }

        $landings = $this->landingData($orders);
        $sources = [];
        $countries = [];
        foreach ($orders as $order) {
            // Sessions without a pageview have no source: they are left out, like from ReferrersReport.
            if (isset($landings[$order['session_id']])) {
                $id = TrafficSource::fromData($landings[$order['session_id']])['id'];
                $sources[$id] ??= ['id' => $id, 'revenue' => 0.0, 'orders' => 0, 'sessions' => []];
                $sources[$id]['revenue'] += $order['revenue'];
                $sources[$id]['orders']++;
                $sources[$id]['sessions'][$order['session_id']] = true;
            }
            $countries[$order['country']] ??= ['name' => $order['country'], 'revenue' => 0.0, 'orders' => 0, 'buyers' => []];
            $countries[$order['country']]['revenue'] += $order['revenue'];
            $countries[$order['country']]['orders']++;
            $countries[$order['country']]['buyers'][$order['visitor']] = true;
        }

        $revenue = round(array_sum(array_column($orders, 'revenue')), 2);
        return [
            'currency' => $currency !== '' ? $currency : null,
            'revenue' => $revenue,
            'orders' => count($orders),
            'buyers' => count(array_unique(array_column($orders, 'visitor'))),
            'slots' => array_map(
                static fn(array $slot): array => ['revenue' => round($slot['revenue'], 2), 'orders' => $slot['orders'], 'buyers' => count($slot['buyers'])],
                $bySlot,
            ),
            'sources' => array_values(array_map(
                static fn(array $row): array => ['revenue' => round($row['revenue'], 2), 'sessions' => count($row['sessions'])] + $row,
                $sources,
            )),
            'countries' => array_values(array_map(
                static fn(array $row): array => ['revenue' => round($row['revenue'], 2), 'buyers' => count($row['buyers'])] + $row,
                $countries,
            )),
        ];
    }

    /**
     * Money brought in by each session from $start to the end of the period, in
     * the currency of most orders: what AcquisitionReport sets beside the visits.
     *
     * @return array{currency: ?string, sessions: array<string, array{revenue: float, orders: int}>}
     */
    public function bySession(string $start): array
    {
        [$currency, , $orders] = self::inMainCurrency($this->orders($start), (int) strtotime($start . ' UTC'));
        $sessions = [];
        foreach ($orders as $order) {
            $sessions[$order['session_id']] ??= ['revenue' => 0.0, 'orders' => 0];
            $sessions[$order['session_id']]['revenue'] += $order['revenue'];
            $sessions[$order['session_id']]['orders']++;
        }
        return ['currency' => $currency !== '' ? $currency : null, 'sessions' => $sessions];
    }

    /**
     * The orders in the currency of most orders made since $since, which
     * also takes the orders without a currency.
     *
     * @param list<array{time: int, currency: string}> $orders
     * @return array{0: string, 1: array<string, int>, 2: list<array<string, mixed>>} the currency ('' without any), orders per currency (most first), the orders kept
     */
    private static function inMainCurrency(array $orders, int $since): array
    {
        $byCurrency = [];
        foreach ($orders as $order) {
            if ($order['currency'] !== '' && $order['time'] >= $since) {
                $byCurrency[$order['currency']] = ($byCurrency[$order['currency']] ?? 0) + 1;
            }
        }
        arsort($byCurrency);
        $currency = (string) (array_key_first($byCurrency) ?? '');
        $orders = array_values(array_filter($orders, static fn(array $order): bool => $order['currency'] === '' || $order['currency'] === $currency));
        return [$currency, $byCurrency, $orders];
    }

    /**
     * The data of the first pageview of each session with an order, which
     * says where the session came from.
     *
     * @param list<array{session_id: string}> $orders
     * @return array<string, array<string, mixed>>
     */
    private function landingData(array $orders): array
    {
        if (!$orders) {
            return [];
        }
        $landings = [];
        $rows = $this->query->periodRows(
            "WITH firsts AS (SELECT session_id, action, ROW_NUMBER() OVER (PARTITION BY session_id ORDER BY timestamp, id) AS n
             FROM user_activity WHERE json_extract(action, '$.name') = 'pageview' AND session_id IN (
                 SELECT session_id FROM user_activity WHERE timestamp >= :start_date AND timestamp <= :end_date AND json_extract(action, '$.data._ml_revenue') IS NOT NULL
             ))
             SELECT session_id, action FROM firsts WHERE n = 1",
        );
        foreach ($rows as $row) {
            $data = json_decode((string) $row['action'], true)['data'] ?? [];
            $landings[$row['session_id']] = is_array($data) ? $data : [];
        }
        return $landings;
    }

    /**
     * Events with a positive amount from $start to the end of the period,
     * oldest first, each `order_id` kept once.
     *
     * @return list<array{id: int, time: int, event: string, revenue: float, currency: string, order_id: ?string, path: string, country: string, country_code: string, session_id: string, visitor: string}>
     */
    private function orders(string $start): array
    {
        $rows = $this->query->rows(
            "SELECT id, session_id, visitor_id, timestamp, action FROM user_activity
             WHERE timestamp >= :start AND timestamp <= :end
               AND json_extract(action, '$.data._ml_revenue') IS NOT NULL
               AND " . ReportQuery::NOT_INTERNAL . $this->query->condition() . '
             ORDER BY timestamp, id',
            [':start' => $start, ':end' => $this->query->period->endText()],
        );
        $orders = [];
        $seen = [];
        foreach ($rows as $row) {
            $action = json_decode((string) $row['action'], true);
            $data = is_array($action['data'] ?? null) ? $action['data'] : [];
            $revenue = $data['_ml_revenue'] ?? null;
            if (!is_numeric($revenue) || (float) $revenue <= 0 || !is_finite((float) $revenue)) {
                continue;
            }
            $orderId = is_scalar($data['order_id'] ?? null) && (string) $data['order_id'] !== '' ? (string) $data['order_id'] : null;
            if ($orderId !== null) {
                if (isset($seen[$orderId])) {
                    continue;
                }
                $seen[$orderId] = true;
            }
            $currency = strtoupper(trim((string) (is_scalar($data['currency'] ?? null) ? $data['currency'] : '')));
            $orders[] = [
                'id' => (int) $row['id'],
                'time' => (int) strtotime($row['timestamp'] . ' UTC'),
                'event' => (string) ($action['name'] ?? ''),
                'revenue' => round((float) $revenue, 2),
                'currency' => preg_match('/^[A-Z]{3}$/', $currency) ? $currency : '',
                'order_id' => $orderId,
                'path' => (string) ($data['path'] ?? '/'),
                'country' => (string) ($data['country'] ?? 'Unknown'),
                'country_code' => (string) ($data['country_code'] ?? 'UN'),
                'city' => (string) ($data['city'] ?? ''),
                'browser' => (string) ($data['browser'] ?? ''),
                'os' => (string) ($data['os'] ?? ''),
                'device' => (string) ($data['device'] ?? ''),
                'session_id' => (string) $row['session_id'],
                'visitor' => (string) ($row['visitor_id'] ?? $row['session_id']),
            ];
        }
        return $orders;
    }

    /**
     * @param list<array{revenue: float, visitor: string}> $orders
     * @return array{revenue: float, orders: int, average_order: float, buyers: int, visitors: int, conversion_rate: float, revenue_per_visitor: float}
     */
    private static function totals(array $orders, int $visitors): array
    {
        $revenue = round(array_sum(array_column($orders, 'revenue')), 2);
        $buyers = count(array_unique(array_column($orders, 'visitor')));
        return [
            'revenue' => $revenue,
            'orders' => count($orders),
            'average_order' => $orders ? round($revenue / count($orders), 2) : 0.0,
            'buyers' => $buyers,
            'visitors' => $visitors,
            'conversion_rate' => $visitors > 0 ? round(min(100, $buyers / $visitors * 100), 2) : 0.0,
            'revenue_per_visitor' => $visitors > 0 ? round($revenue / $visitors, 2) : 0.0,
        ];
    }

    /**
     * Where the visitors paid: the page the order was sent from, and the step of the
     * visit just before it (a page seen or an event), each with its revenue and orders.
     *
     * @param list<array{id: int, time: int, path: string, revenue: float, session_id: string}> $orders
     * @return array{paid_pages: list<array{name: string, revenue: float, orders: int}>, before: list<array{name: string, type: string, revenue: float, orders: int}>}
     */
    private function checkout(array $orders): array
    {
        $paidPages = [];
        $before = [];
        $steps = $this->sessionSteps($orders);
        foreach ($orders as $order) {
            $paidPages[$order['path']] ??= ['name' => $order['path'], 'revenue' => 0.0, 'orders' => 0];
            $paidPages[$order['path']]['revenue'] += $order['revenue'];
            $paidPages[$order['path']]['orders']++;

            // The step before is the last page or event of the visit sent before the order.
            $previous = null;
            foreach ($steps[$order['session_id']] ?? [] as $step) {
                if ($step['id'] === $order['id'] || ($step['time'] > $order['time'])) {
                    break;
                }
                if (!$step['order']) {
                    $previous = $step;
                }
            }
            $key = $previous ? $previous['type'] . ':' . $previous['name'] : 'none:';
            $before[$key] ??= ['name' => $previous['name'] ?? '(none)', 'type' => $previous['type'] ?? 'none', 'revenue' => 0.0, 'orders' => 0];
            $before[$key]['revenue'] += $order['revenue'];
            $before[$key]['orders']++;
        }
        $sort = static function (array $rows): array {
            usort($rows, static fn(array $a, array $b): int => $b['revenue'] <=> $a['revenue']);
            return array_map(static fn(array $row): array => ['revenue' => round($row['revenue'], 2)] + $row, array_slice($rows, 0, 50));
        };
        return ['paid_pages' => $sort(array_values($paidPages)), 'before' => $sort(array_values($before))];
    }

    /**
     * Pages and events of the visits with an order, oldest first, by visit.
     *
     * @param list<array{session_id: string}> $orders
     * @return array<string, list<array{id: int, time: int, type: string, name: string, order: bool}>>
     */
    private function sessionSteps(array $orders): array
    {
        if (!$orders) {
            return [];
        }
        $rows = $this->query->periodRows(
            "SELECT id, session_id, timestamp, action FROM user_activity
             WHERE " . ReportQuery::NOT_INTERNAL . " AND session_id IN (
                 SELECT session_id FROM user_activity WHERE timestamp >= :start_date AND timestamp <= :end_date AND json_extract(action, '$.data._ml_revenue') IS NOT NULL
             )
             ORDER BY timestamp, id",
        );
        $steps = [];
        foreach ($rows as $row) {
            $action = json_decode((string) $row['action'], true);
            $data = is_array($action['data'] ?? null) ? $action['data'] : [];
            $isPageview = ($action['name'] ?? '') === 'pageview';
            $steps[(string) $row['session_id']][] = [
                'id' => (int) $row['id'],
                'time' => (int) strtotime($row['timestamp'] . ' UTC'),
                'type' => $isPageview ? 'pageview' : 'event',
                'name' => $isPageview ? (string) ($data['path'] ?? '/') : (string) ($action['name'] ?? ''),
                'order' => is_numeric($data['_ml_revenue'] ?? null) && (float) $data['_ml_revenue'] > 0,
            ];
        }
        return $steps;
    }

    /**
     * The visitors who paid, most spent first: what they spent, where they came
     * from (their first paying visit), where they are and on what.
     *
     * @param list<array<string, mixed>> $orders
     * @return list<array<string, mixed>>
     */
    private function customers(array $orders): array
    {
        $sources = [];
        foreach ($this->landingData($orders) as $sessionId => $data) {
            $sources[$sessionId] = TrafficSource::fromData($data);
        }
        $customers = [];
        foreach ($orders as $order) {
            $visitor = $order['visitor'];
            $customers[$visitor] ??= [
                'visitor_id' => $visitor,
                'revenue' => 0.0,
                'orders' => 0,
                'first_session_id' => $order['session_id'],
                'source' => $sources[$order['session_id']] ?? null,
            ];
            $customer = &$customers[$visitor];
            $customer['revenue'] += $order['revenue'];
            $customer['orders']++;
            // The latest order says where they are and on what.
            $customer['session_id'] = $order['session_id'];
            $customer['last_order'] = gmdate('Y-m-d H:i:s', $order['time']);
            foreach (['country', 'country_code', 'city', 'browser', 'os', 'device'] as $field) {
                $customer[$field] = $order[$field];
            }
            unset($customer);
        }
        usort($customers, static fn(array $a, array $b): int => $b['revenue'] <=> $a['revenue']);
        return array_map(static fn(array $row): array => ['revenue' => round($row['revenue'], 2)] + $row, array_slice($customers, 0, 50));
    }

    /**
     * Revenue and orders on the slots of the traffic chart.
     *
     * @param list<array{time: int, revenue: float}> $orders
     */
    private function timeseries(array $orders): array
    {
        $points = array_map(
            static fn(array $slot): array => [
                'timestamp' => $slot['timestamp'],
                'label' => $slot['label'],
                'full_label' => $slot['full_label'],
                'revenue' => 0.0,
                'orders' => 0,
            ],
            (new TimeseriesReport($this->query))->get(),
        );
        $index = count($points) - 1;
        foreach (array_reverse($orders) as $order) {
            while ($index > 0 && $points[$index]['timestamp'] > $order['time']) {
                $index--;
            }
            if ($index >= 0 && $points[$index]['timestamp'] <= $order['time']) {
                $points[$index]['revenue'] = round($points[$index]['revenue'] + $order['revenue'], 2);
                $points[$index]['orders']++;
            }
        }
        return $points;
    }

    /**
     * Revenue and orders per event, country, and per channel, source, campaign
     * and landing page of the session the order was made in.
     *
     * @param list<array{event: string, revenue: float, country: string, session_id: string}> $orders
     * @return array<string, list<array{name: string, revenue: float, orders: int}>>
     */
    private function breakdowns(array $orders): array
    {
        $attribution = array_map([AcquisitionReport::class, 'attribution'], $this->landingData($orders));

        $reports = array_fill_keys(['events', 'countries', ...self::ATTRIBUTED], []);
        $add = static function (string $report, string $name, float $revenue) use (&$reports): void {
            $name = trim($name) ?: '(not set)';
            $reports[$report][$name] ??= ['name' => $name, 'revenue' => 0.0, 'orders' => 0];
            $reports[$report][$name]['revenue'] += $revenue;
            $reports[$report][$name]['orders']++;
        };
        foreach ($orders as $order) {
            $add('events', $order['event'], $order['revenue']);
            $add('countries', $order['country'], $order['revenue']);
            foreach (self::ATTRIBUTED as $report) {
                // Sessions without a pageview (sent from a single-page checkout, for example) have no attribution.
                $add($report, $attribution[$order['session_id']][$report] ?? '(unknown)', $order['revenue']);
            }
        }
        foreach ($reports as $key => $rows) {
            usort($rows, static fn(array $a, array $b): int => $b['revenue'] <=> $a['revenue']);
            $reports[$key] = array_map(static fn(array $row): array => ['revenue' => round($row['revenue'], 2)] + $row, array_slice($rows, 0, 100));
        }
        return $reports;
    }
}
