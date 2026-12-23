<?php

declare(strict_types=1);

namespace Petitstats\Tests\Analytics;

use Petitstats\Analytics\Period;
use Petitstats\Analytics\SavedFunnels;
use Petitstats\Analytics\SiteAnalytics;
use Petitstats\Database\Connections;
use PHPUnit\Framework\TestCase;

/** Funnels, goals and journeys, with pages grouped by "*" and visits starting on a page. */
final class FunnelsTest extends TestCase
{
    private const PROMOS = ['type' => 'pageview', 'value' => '/promos/*'];
    private const SHOPS = ['type' => 'pageview', 'value' => '/magasins'];
    private const DONE = ['type' => 'event', 'value' => 'parcours-termine'];

    private int $now;

    protected function setUp(): void
    {
        $this->now = time();
        $db = Connections::forSite('test_site');
        SavedFunnels::ensureTable($db);
        $db->exec('DELETE FROM user_activity');
        $db->exec('DELETE FROM funnels');
    }

    public function testAPatternGroupsPagesAndAVisitCountsOnce(): void
    {
        $this->visit('several', ['/promos/carrefour', '/promos/carrefour/viande', '/promos/auchan', '/magasins', '!parcours-termine']);
        $this->visit('one', ['/promos/lidl', '/magasins']);
        $this->visit('parent', ['/promos', '/magasins', '!parcours-termine']);

        $this->assertSame([2, 2, 1], $this->analytics()->funnelProgress([self::PROMOS, self::SHOPS, self::DONE]));
        $this->assertSame([1], $this->analytics()->funnelProgress([['type' => 'pageview', 'value' => '/promos/carrefour']]), 'Without "*", only the exact page counts.');
    }

    public function testStepsOnlyCountInOrder(): void
    {
        $this->visit('backwards', ['!parcours-termine', '/magasins', '/promos/lidl']);

        $this->assertSame([1, 0, 0], $this->analytics()->funnelProgress([self::PROMOS, self::SHOPS, self::DONE]));
    }

    public function testOnePageviewNeverValidatesTwoSteps(): void
    {
        $this->visit('once', ['/promos/lidl']);
        $this->visit('twice', ['/promos/lidl', '/promos/lidl']);

        $this->assertSame([2, 1], $this->analytics()->funnelProgress([self::PROMOS, self::PROMOS]));
        $journey = $this->analytics()->journey([self::PROMOS, self::PROMOS]);
        $this->assertSame([2, 1], [$journey['entered'], $journey['completed']]);
    }

    public function testEntryOnlyKeepsTheVisitsStartedOnTheFirstStep(): void
    {
        $this->visit('landed', ['/promos/lidl', '/magasins', '!parcours-termine']);
        $this->visit('event-first', ['!clic', '/promos/lidl', '/magasins']);
        $this->visit('home-first', ['/', '/promos/lidl', '/magasins', '!parcours-termine']);
        $steps = [self::PROMOS, self::SHOPS, self::DONE];
        $entryOnly = [self::PROMOS + ['entry_only' => true], self::SHOPS, self::DONE];

        $this->assertSame([3, 3, 2], $this->analytics()->funnelProgress($steps));
        $this->assertSame([2, 2, 1], $this->analytics()->funnelProgress($entryOnly));
        $this->assertSame([[3, 3, 2], [2, 2, 1]], $this->analytics()->funnelsProgress([$steps, $entryOnly]));
    }

    public function testAVisitUnderWayWhenThePeriodStartsDidNotStartInIt(): void
    {
        $this->record('across', 'pageview', ['path' => '/'], 7 * 86400 + 60);
        $this->record('across', 'pageview', ['path' => '/promos/lidl'], 7 * 86400 - 60);

        $this->assertSame([1], $this->analytics()->funnelProgress([self::PROMOS]));
        $this->assertSame([0], $this->analytics()->funnelProgress([self::PROMOS + ['entry_only' => true]]));
    }

    public function testAJourneyCompletesLikeTheFunnelHoweverLongItsPath(): void
    {
        $this->visit('short', ['/promos/lidl', '/magasins', '!parcours-termine']);
        $this->visit('long', ['/promos/lidl', '/magasins', ...array_fill(0, 40, '!clic'), '!parcours-termine']);
        $this->visit('left', ['/promos/lidl', '/magasins']);

        $journey = $this->analytics()->journey([self::PROMOS, self::DONE]);

        $this->assertSame([3, 2], $this->analytics()->funnelProgress([self::PROMOS, self::DONE]));
        $this->assertSame([3, 2], [$journey['entered'], $journey['completed']]);

        // The long path is only shortened where it is drawn: 12 steps, the exit included.
        $drawn = [];
        for ($node = $journey['tree']; $node['children'] !== [];) {
            $node = $this->longest($node['children']);
            $drawn[] = $node['value'];
        }
        $this->assertCount(12, $drawn);
        $this->assertSame(['31 more steps', 'parcours-termine'], array_slice($drawn, -2));
    }

    public function testPageFiltersAcceptPatterns(): void
    {
        $this->visit('promo', ['/', '/promos/lidl']);
        $this->visit('literal', ['/100%_off']);
        $this->visit('home', ['/']);
        $visits = fn(array $pages): int => SiteAnalytics::open('test_site', Period::from('7d', now: $this->now), ['page' => $pages])->summary()['sessions'];

        $this->assertSame(1, $visits(['/promos/*']));
        $this->assertSame(2, $visits(['/promos/*', '/100%*']));
        $this->assertSame(0, $visits(['/nothing/*']));
        $this->assertSame(0, $visits(['/%']), 'Only "*" is special.');
        $this->assertSame(2, $visits(['/']));
    }

    public function testFunnelsSavedBeforePatternsStillRead(): void
    {
        $db = Connections::forSite('test_site');
        $db->exec("INSERT INTO funnels (name, kind, steps) VALUES ('Old', 'funnel', '[{\"type\":\"pageview\",\"value\":\"/magasins\",\"label\":\"Shops\"},{\"type\":\"event\",\"value\":\"parcours-termine\"}]')");
        $this->visit('v', ['/promos/lidl', '/magasins', '!parcours-termine']);

        $old = $this->analytics()->savedFunnels()[0];

        $this->assertSame('Shops', $old['steps'][0]['label']);
        $this->assertSame([1, 1], $this->analytics()->funnelProgress($old['steps']));
    }

    public function testEntryOnlyIsSavedOnAFirstStepThatIsAPage(): void
    {
        $db = Connections::forSite('test_site');
        SavedFunnels::save($db, null, 'Kept', 'funnel', [self::PROMOS + ['entry_only' => true], self::SHOPS + ['entry_only' => true]]);
        SavedFunnels::save($db, null, 'Event', 'goal', [self::DONE + ['entry_only' => true]]);
        SavedFunnels::save($db, null, 'Off', 'goal', [self::PROMOS + ['entry_only' => false]]);

        $steps = array_column($this->analytics()->savedFunnels(), 'steps', 'name');

        $this->assertTrue($steps['Kept'][0]['entry_only'] ?? false);
        foreach ([$steps['Kept'][1], $steps['Event'][0], $steps['Off'][0]] as $step) {
            $this->assertArrayNotHasKey('entry_only', $step);
        }
    }

    public function testPagesMatchingLooksAtEveryPageEverRecorded(): void
    {
        $this->visit('recent', ['/promos/lidl', '/promos/lidl', '/promos']);
        $this->record('old', 'pageview', ['path' => '/promos/auchan'], 60 * 86400);

        $this->assertSame(['/promos/auchan', '/promos/lidl'], $this->analytics()->pagesMatching('/promos/*'));
        $this->assertSame([], $this->analytics()->pagesMatching('/typo/*'));
    }

    /**
     * @param list<array{value: string, children: list<mixed>}> $children
     * @return array{value: string, children: list<mixed>}
     */
    private function longest(array $children): array
    {
        $depth = static function (array $node) use (&$depth): int {
            return 1 + max([0, ...array_map($depth, $node['children'])]);
        };
        usort($children, static fn(array $a, array $b): int => $depth($b) <=> $depth($a));
        return $children[0];
    }

    private function analytics(): SiteAnalytics
    {
        return SiteAnalytics::open('test_site', Period::from('7d', now: $this->now));
    }

    /** @param list<string> $actions pages, or events starting with "!" */
    private function visit(string $sessionId, array $actions): void
    {
        foreach ($actions as $i => $action) {
            $isEvent = str_starts_with($action, '!');
            $this->record($sessionId, $isEvent ? substr($action, 1) : 'pageview', $isEvent ? [] : ['path' => $action], 3600 - $i);
        }
    }

    private function record(string $sessionId, string $name, array $data, int $secondsAgo): void
    {
        $stmt = Connections::forSite('test_site')->prepare('INSERT INTO user_activity (session_id, visitor_id, action, timestamp) VALUES (:session, :session, :action, :timestamp)');
        $stmt->bindValue(':session', $sessionId, SQLITE3_TEXT);
        $stmt->bindValue(':action', (string) json_encode(['name' => $name, 'data' => $data]), SQLITE3_TEXT);
        $stmt->bindValue(':timestamp', gmdate('Y-m-d H:i:s', $this->now - $secondsAgo), SQLITE3_TEXT);
        $stmt->execute();
    }
}
