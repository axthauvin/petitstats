<?php

declare(strict_types=1);

namespace Petitstats\Tests\Tracking;

use Petitstats\Analytics\Period;
use Petitstats\Analytics\SiteAnalytics;
use Petitstats\Analytics\SiteOverview;
use Petitstats\Database\Connections;
use Petitstats\Sites\SiteRegistry;
use Petitstats\Tests\PhpServer;
use Petitstats\Tracking\AiAgents;
use Petitstats\Tracking\AiReads;
use Petitstats\Tracking\PublishedAddresses;
use PHPUnit\Framework\TestCase;

/** Pages read by AI robots, from the report of the website's server to the AI traffic page. */
final class AiReadsTest extends TestCase
{
    private const CHATGPT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot';
    private const CLAUDE = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-User/1.0; +claude-user@anthropic.com)';
    private const GEMINI = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko; compatible; Google-Agent; +https://developers.google.com/crawling/docs/crawlers-fetchers/google-agent) Chrome/140.0.0.0 Safari/537.36';
    private const GENUINE = '104.210.139.195';
    private const STRANGER = '8.8.8.8';

    protected function setUp(): void
    {
        $db = Connections::forSite('test_site');
        foreach (['user_activity', 'ai_reads', 'rate_limits'] as $table) {
            $db->exec('DELETE FROM ' . $table);
        }
        // The published lists, so that no test downloads them.
        foreach ([self::CHATGPT, self::CLAUDE, 'GPTBot/1.2', self::GEMINI] as $userAgent) {
            foreach (AiAgents::match($userAgent)['ranges'] ?? [] as $list) {
                $path = PublishedAddresses::path($list);
                @mkdir(dirname($path), 0775, true);
                file_put_contents($path, json_encode(['prefixes' => [['ipv4Prefix' => '104.210.139.192/28'], ['ipv6Prefix' => '2a03:2880:f800::/45']]]));
            }
        }
    }

    public function testStoresAPageReadByAnAssistant(): void
    {
        $response = $this->report(['path' => '/pricing?ref=1#top']);

        $this->assertSame(200, $response->status);
        $this->assertSame(['success' => true, 'robot' => 'ChatGPT', 'verified' => true], $response->body);
        $this->assertSame([['agent' => 'chatgpt-user', 'kind' => 'answer', 'path' => '/pricing', 'verified' => 1]], $this->stored());
    }

    public function testAFullAddressIsReducedToItsPath(): void
    {
        $this->report(['path' => 'https://example.com/blog/post?x=1']);

        $this->assertSame('/blog/post', $this->stored()[0]['path']);
    }

    public function testNeedsTheSecretKeyOfTheWebsite(): void
    {
        $this->assertSame(403, $this->report(['key' => 'wrong'])->status);
        // The tracking key is public: every page shows it.
        $this->assertSame(403, $this->report(['key' => 'test-key'])->status);
        $this->assertSame(403, $this->report(['key' => ''])->status);
        $this->assertSame(403, $this->report(['site_id' => 'nope'])->status);
        $this->assertSame(403, AiReads::handle('not json')->status);
        $this->assertSame([], $this->stored());
    }

    public function testAWebsiteWithoutAKeyAcceptsNothing(): void
    {
        SiteRegistry::create('no_key', 'No key');
        try {
            $this->assertSame(403, $this->report(['site_id' => 'no_key', 'key' => ''])->status);
        } finally {
            SiteRegistry::delete('no_key');
        }
    }

    public function testIgnoresWhatIsNotAnAiReadingAPage(): void
    {
        $this->assertSame('not_an_ai_robot', $this->report(['user_agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])->body['ignored'] ?? null);
        $this->assertSame('not_a_page', $this->report(['path' => '/_next/static/app.js'])->body['ignored'] ?? null);
        $this->assertSame(400, $this->report(['path' => 'pricing'])->status);
        $this->assertSame([], $this->stored());
    }

    public function testTellsImpostorsFromTheRealRobots(): void
    {
        $this->assertFalse($this->report(['ip' => self::STRANGER])->body['verified']);
        $this->assertTrue($this->report(['ip' => '2a03:2880:f801::1'])->body['verified']);
        $this->assertFalse($this->report(['ip' => '104.210.139.208'])->body['verified'], 'just after the /28');
        // The website did not pass on the robot's address.
        $this->assertNull($this->report(['ip' => ''])->body['verified']);
        $this->assertNull($this->report(['ip' => '10.0.0.4'])->body['verified']);
        // Meta publishes no list, and Claude Code runs on its user's computer.
        $this->assertNull($this->report(['user_agent' => 'meta-externalagent/1.1', 'ip' => self::STRANGER])->body['verified']);
        $this->assertNull($this->report(['user_agent' => 'Claude-User (claude-code/2.1.355; +https://support.anthropic.com/)', 'ip' => self::STRANGER])->body['verified']);
    }

    public function testReportsReadsBesideTheVisitsAiSends(): void
    {
        $this->report(['path' => '/pricing']);
        $this->report(['path' => '/pricing']);
        $this->report(['path' => '/blog', 'user_agent' => self::CLAUDE]);
        $this->report(['path' => '/blog', 'user_agent' => 'GPTBot/1.2']);
        $this->report(['path' => '/.env', 'ip' => self::STRANGER]);
        $this->visit('a', 'https://chatgpt.com/', '/pricing');
        $this->visit('b', 'https://www.google.com/', '/pricing');

        $report = $this->analytics()->aiTraffic();

        $this->assertTrue($report['connected']);
        $previous = ['reads' => 0, 'pages_read' => 0, 'visits' => 0, 'crawled' => 0];
        $this->assertSame(['reads' => 3, 'pages_read' => 2, 'visits' => 1, 'crawled' => 1, 'impostors' => 1, 'previous' => $previous], $report['summary']);
        $this->assertSame([['ChatGPT', 2, 1], ['Claude', 1, 0]], array_map(static fn(array $row): array => [$row['name'], $row['reads'], $row['visits']], $report['assistants']));
        $this->assertSame([['/pricing', 2, 1], ['/blog', 1, 0]], array_map(static fn(array $row): array => [$row['path'], $row['reads'], $row['visits']], $report['pages']));
        $this->assertSame(['GPTBot'], array_column($report['crawlers'], 'name'));
        $this->assertCount(3, $report['latest']);
        $this->assertSame(3, array_sum(array_column($report['timeseries'], 'reads')));
        $this->assertSame(1, array_sum(array_column($report['timeseries'], 'visits')));
    }

    public function testShowsWhatEachAiDoes(): void
    {
        $this->report(['path' => '/pricing']);
        $this->report(['path' => '/pricing', 'user_agent' => self::CLAUDE]);
        $this->report(['path' => '/new', 'user_agent' => self::CLAUDE]);
        $this->report(['path' => '/new', 'user_agent' => self::GEMINI]);
        $this->visit('a', 'https://claude.ai/', '/new');

        $all = $this->analytics()->aiTraffic();
        $this->assertSame(['Claude' => 2, 'ChatGPT' => 1, 'Gemini' => 1], $this->byName($all['assistants']));
        $slots = array_filter(array_map(static fn(array $slot): array => (array) $slot['by'], $all['timeseries']));
        $this->assertEquals(['reads' => 2, 'visits' => 1], end($slots)['Claude']);
        $this->assertSame(2, array_sum($all['assistants'][0]['trend']));
        $this->assertEquals(['Claude' => 1, 'Gemini' => 1], (array) $all['pages'][0]['by']);

        // One AI: its figures and its pages, beside the names of all the others.
        $claude = $this->analytics()->aiTraffic('Claude');
        $this->assertSame([2, 2, 1], [$claude['summary']['reads'], $claude['summary']['pages_read'], $claude['summary']['visits']]);
        $this->assertCount(3, $claude['assistants']);
        $this->assertSame([['/new', 1], ['/pricing', 1]], array_map(static fn(array $page): array => [$page['path'], $page['reads']], $claude['pages']));
        $this->assertSame(['Claude'], array_values(array_unique(array_column($claude['latest'], 'name'))));

        // One page: who reads it, beside all the other pages.
        $new = $this->analytics()->aiTraffic('', '/new');
        $this->assertSame(2, $new['summary']['reads']);
        $this->assertSame(['Claude' => 1, 'Gemini' => 1], $this->byName($new['assistants']));
        $this->assertCount(2, $new['pages']);
        $this->assertSame([], $this->analytics()->aiTraffic('Nobody')['latest']);
    }

    public function testNobodyIsAnImpostorWhenAListIsMissing(): void
    {
        $lists = AiAgents::match(self::GEMINI)['ranges'] ?? [];
        $this->assertFalse(PublishedAddresses::contains($lists, self::STRANGER));

        // Just tried, so that the test downloads nothing.
        unlink(PublishedAddresses::path($lists[1]));
        touch(PublishedAddresses::path($lists[1]) . '.checked');

        $this->assertNull(PublishedAddresses::contains($lists, self::STRANGER));
        $this->assertTrue(PublishedAddresses::contains($lists, self::GENUINE));
    }

    public function testVisitsShowBeforeTheServerIsSetUp(): void
    {
        $this->visit('a', 'https://chatgpt.com/', '/');

        $report = $this->analytics()->aiTraffic();

        $this->assertFalse($report['connected']);
        $this->assertSame(1, $report['summary']['visits']);
    }

    public function testTheKeyStaysTheSameAndIsOnlyForAdministrators(): void
    {
        $key = SiteRegistry::serverKey('test_site');

        $this->assertSame($key, SiteRegistry::serverKey('test_site'));
        $this->assertNotSame('test-key', $key);
        $this->assertStringNotContainsString($key, (string) json_encode([SiteRegistry::withoutServerKeys(), SiteOverview::all()]));
        $this->assertArrayNotHasKey('server_key', SiteRegistry::guestView((array) SiteRegistry::find('test_site')));
    }

    public function testTheEndpointOnlyAcceptsPosts(): void
    {
        $server = PhpServer::start(dirname(__DIR__, 3));
        try {
            $get = stream_context_create(['http' => ['ignore_errors' => true]]);
            file_get_contents($server->url . '/ai.php', false, $get);
            $this->assertStringContainsString('405', $http_response_header[0]);

            $post = stream_context_create(['http' => ['method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => $this->payload([]), 'ignore_errors' => true]]);
            $body = json_decode((string) file_get_contents($server->url . '/ai.php', false, $post), true);
            $this->assertSame('ChatGPT', $body['robot'] ?? null);
        } finally {
            $server->stop();
        }
    }

    /**
     * @param list<array<string, mixed>> $robots
     * @return array<string, int>
     */
    private function byName(array $robots): array
    {
        return array_column($robots, 'reads', 'name');
    }

    /** @param array<string, string> $fields */
    private function report(array $fields): \Petitstats\Tracking\TrackingResponse
    {
        return AiReads::handle($this->payload($fields));
    }

    /** @param array<string, string> $fields */
    private function payload(array $fields): string
    {
        return (string) json_encode($fields + ['site_id' => 'test_site', 'key' => SiteRegistry::serverKey('test_site'), 'path' => '/', 'user_agent' => self::CHATGPT, 'ip' => self::GENUINE]);
    }

    private function visit(string $session, string $referrer, string $path): void
    {
        $stmt = Connections::forSite('test_site')->prepare('INSERT INTO user_activity (session_id, visitor_id, action) VALUES (:session, :session2, :action)');
        $stmt->bindValue(':session', $session, SQLITE3_TEXT);
        $stmt->bindValue(':session2', $session, SQLITE3_TEXT);
        $stmt->bindValue(':action', json_encode(['name' => 'pageview', 'data' => ['path' => $path, 'referrer' => $referrer]]), SQLITE3_TEXT);
        $stmt->execute();
    }

    private function analytics(): SiteAnalytics
    {
        return SiteAnalytics::open('test_site', Period::from('7d', null, null, time() + 1));
    }

    /** @return list<array<string, mixed>> */
    private function stored(): array
    {
        $result = Connections::forSite('test_site')->query('SELECT agent, kind, path, verified FROM ai_reads ORDER BY id');
        $rows = [];
        while ($result && ($row = $result->fetchArray(SQLITE3_ASSOC))) {
            $rows[] = $row;
        }
        return $rows;
    }
}
