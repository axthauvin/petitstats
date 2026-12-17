<?php

declare(strict_types=1);

namespace Petitstats\Tests\Mcp;

use InvalidArgumentException;
use Petitstats\Database\Connections;
use Petitstats\Mcp\AnalyticsTools;
use PHPUnit\Framework\TestCase;

/** The get_revenue and list_revenue_events tools, called as an assistant would. */
final class RevenueToolsTest extends TestCase
{
    protected function setUp(): void
    {
        Connections::forSite('test_site')->exec('DELETE FROM user_activity');

        $this->record('s1', 'v1', 'pageview', ['path' => '/', 'referrer' => 'https://www.google.com/'], 3 * 86400);
        $this->record('s1', 'v1', 'purchase', ['_ml_revenue' => 30, 'currency' => 'EUR', 'order_id' => 'A', 'product' => 'Pro', 'path' => '/checkout', 'country' => 'France'], 3 * 86400 - 60);
        // The confirmation page reloaded: order A counts once.
        $this->record('s1', 'v1', 'purchase', ['_ml_revenue' => 30, 'currency' => 'EUR', 'order_id' => 'A', 'product' => 'Pro'], 3 * 86400 - 120);
        $this->record('s2', 'v2', 'pageview', ['path' => '/pricing'], 86400);
        $this->record('s2', 'v2', 'subscription', ['_ml_revenue' => 10, 'product' => 'Pro monthly', 'path' => '/pricing'], 86400 - 60);
        $this->record('s3', 'v3', 'purchase', ['_ml_revenue' => 99, 'currency' => 'USD'], 3600);
        $this->record('s4', 'v4', 'pageview', ['path' => '/'], 1800);
        $this->record('old', 'v5', 'purchase', ['_ml_revenue' => 20, 'currency' => 'EUR'], 9 * 86400);
    }

    public function testGetRevenueComparesWithThePreviousPeriodAndBreaksItDown(): void
    {
        $revenue = $this->call('get_revenue');

        $this->assertSame('EUR', $revenue['currency']);
        $this->assertSame(['value' => 40.0, 'previous' => 20.0, 'change' => 20.0, 'change_percent' => 100.0], $revenue['summary']['revenue'], 'The payment without a currency counts in EUR, the USD one apart.');
        $this->assertSame(2, $revenue['summary']['payments']['value']);
        $this->assertSame(20.0, $revenue['summary']['average_payment']['value']);
        $this->assertSame(2, $revenue['summary']['paying_visitors']['value']);
        $this->assertSame([
            ['currency' => 'USD', 'revenue' => 99.0, 'payments' => 1],
            ['currency' => 'EUR', 'revenue' => 40.0, 'payments' => 2],
        ], $revenue['by_currency']);
        $this->assertSame([
            ['name' => 'purchase', 'revenue' => 30.0, 'payments' => 1],
            ['name' => 'subscription', 'revenue' => 10.0, 'payments' => 1],
        ], $revenue['by_event']);
        $this->assertSame(['Pro', 'Pro monthly'], array_column($revenue['by_product'], 'name'));

        $this->assertSame('day', $revenue['interval']);
        $this->assertCount(8, $revenue['timeseries'], 'The 7 days and the partial day they start in.');
        $this->assertSame(gmdate('Y-m-d', time() - 3 * 86400), array_values(array_filter($revenue['timeseries'], static fn(array $day): bool => $day['revenue'] === 30.0))[0]['date']);
        $this->assertSame(40.0, array_sum(array_column($revenue['timeseries'], 'revenue')));
    }

    public function testGetRevenuePerWeekStartsOnMonday(): void
    {
        $revenue = $this->call('get_revenue', ['interval' => 'week']);

        $this->assertSame('week', $revenue['interval']);
        foreach ($revenue['timeseries'] as $week) {
            $this->assertSame('1', gmdate('N', (int) strtotime($week['date'] . ' UTC')));
        }
        $this->assertSame(2, array_sum(array_column($revenue['timeseries'], 'payments')), 'The USD payment is not added to the EUR ones.');
    }

    public function testGetRevenueRejectsAnUnknownInterval(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->call('get_revenue', ['interval' => 'month']);
    }

    public function testListRevenueEventsGivesEachPaymentNewestFirst(): void
    {
        $first = $this->call('list_revenue_events', ['limit' => 2]);

        $this->assertSame(3, $first['total']);
        $this->assertSame(2, $first['next_offset']);
        $this->assertSame(['s3', 's2'], array_column($first['payments'], 'visit_id'));
        $this->assertSame('USD', $first['payments'][0]['currency']);
        $this->assertNull($first['payments'][0]['source'], 'A visit without a pageview has no source.');
        $this->assertNull($first['payments'][1]['currency']);

        $last = $this->call('list_revenue_events', ['limit' => 2, 'offset' => 2]);

        $this->assertNull($last['next_offset']);
        $payment = $last['payments'][0];
        $this->assertSame(gmdate('c', (int) strtotime($payment['time'])), $payment['time']);
        unset($payment['time']);
        $this->assertSame([
            'event' => 'purchase',
            'amount' => 30.0,
            'currency' => 'EUR',
            'order_id' => 'A',
            'product' => 'Pro',
            'page' => '/checkout',
            'source' => 'Google',
            'channel' => 'Organic Search',
            'country' => 'France',
            'visit_id' => 's1',
        ], $payment);
    }

    public function testListRevenueEventsFollowsTheFilters(): void
    {
        $payments = $this->call('list_revenue_events', ['filters' => ['page' => ['/pricing']]]);

        $this->assertSame(['s2'], array_column($payments['payments'], 'visit_id'));
    }

    /** @param array<string, mixed> $arguments */
    private function call(string $name, array $arguments = []): array
    {
        foreach (AnalyticsTools::all() as $tool) {
            if ($tool->name === $name) {
                return $tool->call(['site_id' => 'test_site'] + $arguments);
            }
        }
        $this->fail("No {$name} tool.");
    }

    /** Stores an event the way track.php does, `$secondsAgo` before now. */
    private function record(string $sessionId, string $visitorId, string $name, array $data, int $secondsAgo): void
    {
        $stmt = Connections::forSite('test_site')->prepare('INSERT INTO user_activity (session_id, visitor_id, action, timestamp) VALUES (:session, :visitor, :action, :timestamp)');
        $stmt->bindValue(':session', $sessionId, SQLITE3_TEXT);
        $stmt->bindValue(':visitor', $visitorId, SQLITE3_TEXT);
        $stmt->bindValue(':action', (string) json_encode(['name' => $name, 'data' => $data]), SQLITE3_TEXT);
        $stmt->bindValue(':timestamp', gmdate('Y-m-d H:i:s', time() - $secondsAgo), SQLITE3_TEXT);
        $stmt->execute();
    }
}
