<?php

declare(strict_types=1);

namespace Petitstats\Tests\Analytics;

use Petitstats\Analytics\Orders;
use Petitstats\Analytics\Period;
use Petitstats\Analytics\SiteAnalytics;
use Petitstats\Database\Connections;
use PHPUnit\Framework\TestCase;

final class SiteAnalyticsTest extends TestCase
{
    private int $now;

    protected function setUp(): void
    {
        $this->now = time();
        Connections::forSite('test_site')->exec('DELETE FROM user_activity');
        Connections::forSite('test_site')->exec('DELETE FROM bot_activity');
    }

    public function testSummaryCountsVisitorsSessionsAndPageviews(): void
    {
        $this->record('s1', 'v1', 'pageview', ['path' => '/'], 3600);
        $this->record('s1', 'v1', 'pageview', ['path' => '/pricing'], 3500);
        $this->record('s2', 'v1', 'pageview', ['path' => '/'], 1800);
        $this->record('s3', 'v2', 'signup', [], 600);

        $summary = $this->analytics('7d')->summary();

        $this->assertSame(2, $summary['visitors']);
        $this->assertSame(3, $summary['sessions']);
        $this->assertSame(3, $summary['pageviews']);
        $this->assertSame(4, $summary['events']);
    }

    public function testVisitorsSeenInAnEarlierVisitAreReturning(): void
    {
        $this->record('earlier', 'v1', 'pageview', ['path' => '/'], 9 * 86400);
        $this->record('again', 'v1', 'pageview', ['path' => '/'], 3600);
        $this->record('first', 'v2', 'pageview', ['path' => '/'], 7200);
        $this->record('second', 'v2', 'pageview', ['path' => '/'], 1800);
        $this->record('once', 'v3', 'pageview', ['path' => '/'], 600);
        $this->record('gone', 'v4', 'pageview', ['path' => '/'], 9 * 86400);
        $this->record('gone_too', 'v4', 'pageview', ['path' => '/'], 8 * 86400);

        $summary = $this->analytics('7d')->summary();

        $this->assertSame(3, $summary['visitors']);
        $this->assertSame(2, $summary['returning_visitors'], 'v1 came back from an earlier period, v2 within it; v3 came once and v4 not at all.');
        $this->assertSame(1, $summary['previous']['returning_visitors']);
    }

    public function testVisitsWithASingleActionCountAsBounces(): void
    {
        $this->record('s1', 'v1', 'pageview', ['path' => '/'], 3600);
        $this->record('s1', 'v1', 'pageview', ['path' => '/pricing'], 3540);
        $this->record('s2', 'v2', 'pageview', ['path' => '/'], 600);

        $summary = $this->analytics('7d')->summary();

        $this->assertSame(50.0, $summary['bounce_rate']);
        $this->assertSame(30.0, $summary['avg_duration_seconds']);
    }

    public function testEventsOutsideThePeriodAreIgnored(): void
    {
        $this->record('old', 'v1', 'pageview', ['path' => '/'], 10 * 86400);
        $this->record('new', 'v2', 'pageview', ['path' => '/'], 3600);

        $this->assertSame(1, $this->analytics('7d')->summary()['visitors']);
    }

    public function testSummaryComparesWithThePreviousPeriod(): void
    {
        $this->record('before', 'v1', 'pageview', ['path' => '/'], 8 * 86400);
        $this->record('now1', 'v2', 'pageview', ['path' => '/'], 3600);
        $this->record('now2', 'v3', 'pageview', ['path' => '/'], 1800);

        $this->assertSame('+1', $this->analytics('7d')->summary()['deltas']['visitors']);
    }

    public function testTopEventsLeaveOutTheTrackersInternalSignals(): void
    {
        $this->record('s1', 'v1', '_ml_engaged', ['path' => '/'], 3600);
        $this->record('s1', 'v1', 'signup', ['path' => '/'], 3500);
        // "_" is a single-character wildcard in LIKE: "xml_export" must not pass for internal.
        $this->record('s1', 'v1', 'xml_export', ['path' => '/'], 3400);

        $events = $this->analytics('7d')->topEvents();

        $this->assertEqualsCanonicalizing(['signup', 'xml_export'], array_column($events, 'name'));
        $this->assertSame([50.0, 50.0], array_column($events, 'percentage'));
    }

    public function testInternalSignalsDoNotSaveAVisitFromBouncing(): void
    {
        $this->record('engaged', 'v1', 'pageview', ['path' => '/'], 3600);
        $this->record('engaged', 'v1', '_ml_engaged', ['path' => '/'], 3590);
        $this->record('exported', 'v2', 'pageview', ['path' => '/'], 1800);
        $this->record('exported', 'v2', 'xml_export', ['path' => '/'], 1790);

        $this->assertSame(50.0, $this->analytics('7d')->summary()['bounce_rate']);
    }

    public function testTheChartEndsWithTheHourUnderWayAndForecastsTheNextOne(): void
    {
        $this->now = intdiv(time(), 3600) * 3600 + 900; // a quarter past the hour
        for ($hour = 1; $hour <= 3; $hour++) {
            for ($view = 0; $view < 4; $view++) {
                $this->record("s{$hour}-{$view}", "v{$hour}-{$view}", 'pageview', ['path' => '/'], $hour * 3600 + $view * 60);
            }
        }
        $this->record('now', 'v-now', 'pageview', ['path' => '/'], 60);

        $timeseries = $this->analytics('24h')->timeseries();
        $last = $timeseries[count($timeseries) - 1];

        // No slot for the hour that has not started yet: it would show a drop to zero.
        $this->assertCount(25, $timeseries);
        $this->assertSame($this->now - 900, (int) $last['timestamp']);
        // The hour under way keeps its real count.
        $this->assertTrue($last['in_progress']);
        $this->assertSame(0.25, $last['progress']);
        $this->assertSame(1, $last['pageviews']);
        // The next hour repeats the hour under way: 1 view so far, plus 3/4 of an hour at 4 views an hour.
        $this->assertSame($this->now - 900 + 3600, $last['next']['timestamp']);
        $this->assertSame(4, $last['next']['pageviews']);
        $this->assertSame(3, $last['next']['forecast_from']);
        $this->assertArrayNotHasKey('next', $timeseries[count($timeseries) - 2]);
    }

    public function testTheForecastFollowsARiseInTheHourUnderWay(): void
    {
        $this->now = intdiv(time(), 3600) * 3600 + 2700; // a quarter to the next hour
        for ($hour = 1; $hour <= 3; $hour++) {
            $this->record("s{$hour}-a", "v{$hour}-a", 'pageview', ['path' => '/'], $hour * 3600);
            $this->record("s{$hour}-b", "v{$hour}-b", 'pageview', ['path' => '/'], $hour * 3600 + 60);
        }
        for ($view = 0; $view < 30; $view++) {
            $this->record("now-{$view}", "v-now-{$view}", 'pageview', ['path' => '/'], 60 + $view * 60);
        }

        $timeseries = $this->analytics('24h')->timeseries();
        $last = $timeseries[count($timeseries) - 1];

        $this->assertSame(30, $last['pageviews']);
        // 30 views so far, and a quarter of an hour to go at 2 views an hour: not dragged down to the earlier hours.
        $this->assertSame(31, $last['next']['pageviews']);
    }

    public function testTopPagesAreSortedByViews(): void
    {
        $this->record('s1', 'v1', 'pageview', ['path' => '/pricing', 'title' => 'Pricing'], 3600);
        $this->record('s2', 'v2', 'pageview', ['path' => '/pricing', 'title' => 'Pricing'], 3000);
        $this->record('s2', 'v2', 'pageview', ['path' => '/'], 2900);

        $pages = $this->analytics('7d')->topPages();

        $this->assertSame(['/pricing', '/'], array_column($pages, 'path'));
        $this->assertSame('Pricing', $pages[0]['title']);
        $this->assertSame(2, $pages[0]['views']);
        $this->assertSame(66.7, $pages[0]['percentage']);
    }

    public function testTopPagesShowTheTitleMostOftenSeenNotTheLastAlphabetically(): void
    {
        $path = '/promos/carrefour/foie-gras';
        $this->record('s1', 'v1', 'pageview', ['path' => $path, 'title' => 'Promo foie gras Carrefour'], 3600);
        $this->record('s2', 'v2', 'pageview', ['path' => $path, 'title' => 'Promo foie gras Carrefour'], 3000);
        // Sent by an older tracker with the title of the page just left.
        $this->record('s3', 'v3', 'pageview', ['path' => $path, 'title' => 'Tes magasins'], 2000);

        $pages = $this->analytics('7d')->topPages();

        $this->assertSame('Promo foie gras Carrefour', $pages[0]['title']);
        $this->assertSame(3, $pages[0]['views']);
    }

    public function testTopPagesShowTheLatestTitleOnATie(): void
    {
        $this->record('s1', 'v1', 'pageview', ['path' => '/pricing', 'title' => 'Tarifs'], 3600);
        $this->record('s2', 'v2', 'pageview', ['path' => '/pricing', 'title' => 'Pricing'], 600);
        $this->record('s3', 'v3', 'pageview', ['path' => '/about'], 300);

        $pages = array_column($this->analytics('7d')->topPages(), 'title', 'path');

        $this->assertSame('Pricing', $pages['/pricing']);
        $this->assertSame('/about', $pages['/about']);
    }

    public function testReferrersCountEachVisitOnceFromItsFirstPageview(): void
    {
        $this->record('s1', 'v1', 'pageview', ['path' => '/', 'referrer' => 'google.com'], 3600);
        $this->record('s1', 'v1', 'pageview', ['path' => '/pricing', 'referrer' => 'google.com'], 3500);
        $this->record('s1', 'v1', 'pageview', ['path' => '/about', 'referrer' => 'google.com'], 3400);
        $this->record('s2', 'v2', 'pageview', ['path' => '/', 'referrer' => 'news.ycombinator.com'], 1800);
        $this->record('s3', 'v3', 'pageview', ['path' => '/'], 900);
        $this->record('s3', 'v3', 'pageview', ['path' => '/pricing', 'referrer' => 'google.com'], 800);

        $referrers = $this->analytics('7d')->topReferrers();

        $this->assertEquals(['google.com' => 1, 'news.ycombinator.com' => 1, 'direct' => 1], array_column($referrers, 'visits', 'domain'));
        $this->assertSame([33.3, 33.3, 33.3], array_column($referrers, 'percentage'));
    }

    public function testASourceCountsAllOfItsVisitsWhateverPageTheyLandOn(): void
    {
        // Each visit lands on a different page: a source is still one row with every visit.
        for ($i = 0; $i < 160; $i++) {
            $this->record("g{$i}", "vg{$i}", 'pageview', ['path' => "/post-{$i}", 'referrer' => $i % 2 ? 'www.google.fr' : 'google.com'], 3600 - $i);
        }
        $this->record('h1', 'vh1', 'pageview', ['path' => '/', 'referrer' => 'news.ycombinator.com'], 100);

        $referrers = $this->analytics('7d')->topReferrers();

        $this->assertSame(['google' => 160, 'hacker-news' => 1], array_column($referrers, 'visits', 'id'));
        $this->assertSame([99.4, 0.6], array_column($referrers, 'percentage'));
    }

    public function testTheSourceFilterKeepsTheVisitsFromThoseSources(): void
    {
        $this->record('google-fr', 'v1', 'pageview', ['path' => '/', 'referrer' => 'https://www.google.fr/'], 3600);
        $this->record('google-com', 'v2', 'pageview', ['path' => '/', 'referrer' => 'google.com'], 3500);
        $this->record('chatgpt-utm', 'v3', 'pageview', ['path' => '/', 'utm_source' => 'chatgpt.com'], 3400);
        $this->record('chatgpt-nested', 'v4', 'pageview', ['path' => '/', 'referrer' => '', 'utm' => ['utm_source' => 'chat.openai.com']], 3300);
        $this->record('newsletter', 'v5', 'pageview', ['path' => '/', 'referrer' => null, 'utm_source' => 'newsletter'], 3200);
        $this->record('direct', 'v6', 'pageview', ['path' => '/'], 3100);
        $this->record('direct-empty', 'v7', 'pageview', ['path' => '/', 'referrer' => ''], 3000);
        $this->record('hn', 'v8', 'pageview', ['path' => '/', 'referrer' => 'news.ycombinator.com'], 2900);

        $sessions = fn(array $sources): int => SiteAnalytics::open('test_site', Period::from('7d', now: $this->now), ['source' => $sources])->summary()['sessions'];

        $this->assertSame(2, $sessions(['google']));
        $this->assertSame(2, $sessions(['chatgpt']));
        $this->assertSame(1, $sessions(['newsletter']));
        $this->assertSame(2, $sessions(['direct']));
        $this->assertSame(3, $sessions(['google', 'hacker-news']));
        $this->assertSame(0, $sessions(['bing']));
    }

    public function testKnownAndUtmOnlySourcesAreNamedAndAiTrafficGetsItsOwnChannel(): void
    {
        $this->record('search', 'v1', 'pageview', ['path' => '/', 'referrer' => 'www.google.fr'], 3600);
        $this->record('ai', 'v2', 'pageview', ['path' => '/', 'utm_source' => 'chatgpt.com'], 1800);
        $this->record('gemini', 'v3', 'pageview', ['path' => '/', 'utm_source' => 'gemini.google.com'], 900);
        $this->record('mistral', 'v4', 'pageview', ['path' => '/', 'utm_source' => 'chat.mistral.ai'], 600);
        $this->record('qwen', 'v5', 'pageview', ['path' => '/', 'utm_source' => 'qwen.ai'], 300);
        $this->record('you', 'v6', 'pageview', ['path' => '/', 'utm_source' => 'you.com'], 120);

        $referrers = $this->analytics('7d')->topReferrers();
        $names = array_column($referrers, 'name', 'id');
        $this->assertSame('Google', $names['google']);
        $this->assertSame('ChatGPT', $names['chatgpt']);
        $this->assertSame('Gemini', $names['gemini']);
        $this->assertSame('Mistral Le Chat', $names['mistral']);
        $this->assertSame('Qwen', $names['qwen']);
        $this->assertSame('You.com', $names['you-com']);

        $acquisition = $this->analytics('7d')->acquisition();
        $channels = array_column($acquisition['channels'], 'sessions', 'name');
        $sources = array_column($acquisition['sources'], 'sessions', 'name');
        $this->assertSame(5, $channels['AI assistants']);
        $this->assertSame(1, $channels['Organic Search']);
        $this->assertSame(1, $sources['ChatGPT']);
        $this->assertSame(1, $sources['Gemini']);
        $this->assertSame(1, $sources['Mistral Le Chat']);
        $this->assertSame(1, $sources['Qwen']);
        $this->assertSame(1, $sources['You.com']);
        $this->assertSame(1, $sources['Google']);
    }

    public function testAUtmSourceWrittenAsAWordNamesTheSiteItStandsFor(): void
    {
        $this->record('tiktok', 'v1', 'pageview', ['path' => '/', 'utm_source' => 'tiktok'], 3600);
        $this->record('fb', 'v2', 'pageview', ['path' => '/', 'utm_source' => 'fb'], 3500);
        $this->record('facebook', 'v3', 'pageview', ['path' => '/', 'referrer' => 'https://l.facebook.com/'], 3400);
        $this->record('newsletter', 'v4', 'pageview', ['path' => '/', 'utm_source' => 'newsletter'], 3300);

        $referrers = array_column($this->analytics('7d')->topReferrers(), null, 'id');

        $this->assertSame(['TikTok', 'tiktok.com', 'https://www.tiktok.com'], [$referrers['tiktok']['name'], $referrers['tiktok']['domain'], $referrers['tiktok']['url']]);
        $this->assertSame(2, $referrers['facebook']['visits']);
        // A word that names no known site keeps its name, without a link.
        $this->assertSame('newsletter', $referrers['newsletter']['name']);
        $this->assertNull($referrers['newsletter']['url']);
    }

    public function testAcquisitionComparesWithThePreviousPeriodAndAddsTheMoney(): void
    {
        // This week: two visits from Google, one of them buying twice; last week: one from Google, two from GitHub.
        $this->record('now1', 'v1', 'pageview', ['path' => '/pricing', 'referrer' => 'https://www.google.com/'], 3600);
        $this->record('now1', 'v1', 'purchase', ['_ml_revenue' => 30, 'currency' => 'EUR', 'order_id' => 'A'], 3500);
        $this->record('now1', 'v1', 'purchase', ['_ml_revenue' => 12.5, 'currency' => 'EUR', 'order_id' => 'B'], 3400);
        $this->record('now2', 'v2', 'pageview', ['path' => '/', 'referrer' => 'https://www.google.com/'], 7200);
        $this->record('old1', 'v3', 'pageview', ['path' => '/', 'referrer' => 'https://www.google.com/'], 8 * 86400);
        $this->record('old2', 'v4', 'pageview', ['path' => '/', 'referrer' => 'https://github.com/'], 9 * 86400);
        $this->record('old3', 'v5', 'pageview', ['path' => '/', 'referrer' => 'https://github.com/'], 10 * 86400);

        $sources = array_column($this->analytics('7d')->acquisition()['sources'], null, 'name');

        $this->assertEquals(['sessions' => 2, 'previous_sessions' => 1, 'revenue' => 42.5, 'orders' => 2, 'paying_sessions' => 1], array_intersect_key($sources['Google'], array_flip(['sessions', 'previous_sessions', 'revenue', 'orders', 'paying_sessions'])));
        // A source of the previous period only is still listed, to show that it faded.
        $this->assertSame(0, $sources['GitHub']['sessions']);
        $this->assertSame(2, $sources['GitHub']['previous_sessions']);
        $this->assertNull($this->analytics('all')->acquisition()['sources'][0]['previous_sessions']);
    }

    public function testRevenueSaysWherePeoplePaidAndWhoTheyAre(): void
    {
        $this->record('s1', 'v1', 'pageview', ['path' => '/', 'referrer' => 'https://www.google.com/', 'country' => 'France', 'country_code' => 'FR', 'browser' => 'Firefox'], 3600);
        $this->record('s1', 'v1', 'pageview', ['path' => '/pricing'], 3500);
        $this->record('s1', 'v1', 'add_to_cart', ['path' => '/pricing'], 3400);
        $this->record('s1', 'v1', 'purchase', ['_ml_revenue' => 30, 'currency' => 'EUR', 'path' => '/checkout', 'country' => 'France', 'country_code' => 'FR', 'browser' => 'Firefox'], 3300);
        $this->record('s2', 'v2', 'pageview', ['path' => '/checkout'], 1800);
        $this->record('s2', 'v2', 'purchase', ['_ml_revenue' => 10, 'currency' => 'EUR', 'path' => '/checkout'], 1700);

        $revenue = $this->analytics('7d')->revenue();

        $this->assertSame([['revenue' => 40.0, 'name' => '/checkout', 'orders' => 2]], $revenue['breakdowns']['paid_pages']);
        $before = array_column($revenue['breakdowns']['before'], null, 'name');
        $this->assertSame('event', $before['add_to_cart']['type']);
        $this->assertSame(30.0, $before['add_to_cart']['revenue']);
        $this->assertSame('pageview', $before['/checkout']['type']);
        $this->assertSame(['v1', 'v2'], array_column($revenue['customers'], 'visitor_id'));
        $this->assertSame('Google', $revenue['customers'][0]['source']['name']);
        $this->assertSame('FR', $revenue['customers'][0]['country_code']);
    }

    public function testBotActivityIsSummarisedByReasonAndAgent(): void
    {
        $this->recordBot('known_bot_user_agent', 'Googlebot/2.1', 'ip-1', 3600);
        $this->recordBot('known_bot_user_agent', 'Googlebot/2.1', 'ip-2', 1800);
        $this->recordBot('webdriver', 'Mozilla/5.0', 'ip-1', 600);
        $this->recordBot('webdriver', 'Old', 'ip-3', 10 * 86400);

        $bots = $this->analytics('7d')->botActivity();

        $this->assertSame(3, $bots['total']);
        $this->assertSame([['reason' => 'known_bot_user_agent', 'count' => 2], ['reason' => 'webdriver', 'count' => 1]], $bots['reasons']);
        $this->assertCount(3, $bots['recent']);
    }

    public function testBotActivityIsGroupedByRobotAndCategory(): void
    {
        $chrome = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36';
        $this->recordBot('known_bot_user_agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'ip-1', 3600);
        $this->recordBot('known_bot_user_agent', 'Googlebot-Image/1.0', 'ip-2', 1800);
        $this->recordBot('known_bot_user_agent', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ChatGPT-User/1.0; +https://openai.com/bot)', 'ip-3', 1800);
        $this->recordBot('client:platform_mismatch', $chrome, 'ip-4', 600, 'DE');
        $this->recordBot('internal_traffic', $chrome, 'ip-5', 600);
        $this->recordBot('client:no_interaction', $chrome, 'ip-6', 300);

        $bots = $this->analytics('7d')->botActivity();

        $this->assertSame(1, $bots['internal']);
        $this->assertSame(1, $bots['left']);
        $this->assertSame(['search' => 2, 'automated' => 1, 'other' => 1], array_column($bots['categories'], 'count', 'category'));
        $this->assertSame([['reason' => 'client:platform_mismatch', 'count' => 1]], $bots['categories'][1]['reasons']);
        $this->assertSame(['Google' => 2, 'ChatGPT' => 1, 'Chrome · Linux' => 1], array_column($bots['bots'], 'count', 'name'));
        $this->assertSame(4, array_sum(array_column($bots['series'], 'count')));
        $this->assertSame('Chrome · Linux', $bots['recent'][2]['bot']['name']);
        $this->assertSame('DE', $bots['recent'][2]['country_code']);
        $this->assertNull($bots['recent'][0]['bot']);
        $this->assertNull($bots['recent'][1]['bot']);
    }

    public function testRevenueAddsUpOrdersAndCountsAnOrderIdOnce(): void
    {
        $this->record('s1', 'v1', 'pageview', ['path' => '/shop'], 3600);
        $this->record('s1', 'v1', 'purchase', ['_ml_revenue' => 40, 'currency' => 'eur', 'order_id' => 'A1'], 3500);
        $this->record('s1', 'v1', 'purchase', ['_ml_revenue' => 40, 'currency' => 'EUR', 'order_id' => 'A1'], 3400);
        $this->record('s2', 'v2', 'pageview', ['path' => '/'], 1800);
        $this->record('s2', 'v2', 'purchase', ['_ml_revenue' => '20.5'], 1700);
        $this->record('s3', 'v3', 'pageview', ['path' => '/'], 900);
        $this->record('s3', 'v3', 'signup', ['revenue' => 75], 800);

        $revenue = $this->analytics('7d')->revenue();

        $this->assertSame('EUR', $revenue['currency']);
        $this->assertSame(60.5, $revenue['summary']['revenue'], 'The reloaded A1 counts once, an order without currency counts in EUR, a plain revenue property is not money.');
        $this->assertSame(2, $revenue['summary']['orders']);
        $this->assertSame(30.25, $revenue['summary']['average_order']);
        $this->assertSame(66.67, $revenue['summary']['conversion_rate'], '2 of the 3 visitors bought.');
        $this->assertSame(60.5, array_sum(array_column($revenue['timeseries'], 'revenue')));
    }

    public function testRevenueOnlyAddsUpTheMainCurrency(): void
    {
        $this->record('s1', 'v1', 'purchase', ['_ml_revenue' => 10, 'currency' => 'EUR'], 3600);
        $this->record('s2', 'v2', 'purchase', ['_ml_revenue' => 15, 'currency' => 'EUR'], 1800);
        $this->record('s3', 'v3', 'purchase', ['_ml_revenue' => 99, 'currency' => 'USD'], 600);

        $revenue = $this->analytics('7d')->revenue();

        $this->assertSame(25.0, $revenue['summary']['revenue']);
        $this->assertSame([['currency' => 'USD', 'orders' => 1]], $revenue['other_currencies']);
    }

    public function testRevenueIsAttributedToTheSessionsFirstPageview(): void
    {
        $this->record('s1', 'v1', 'pageview', ['path' => '/blog', 'utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'launch'], 3600);
        $this->record('s1', 'v1', 'pageview', ['path' => '/checkout'], 3500);
        $this->record('s1', 'v1', 'purchase', ['_ml_revenue' => 30, 'path' => '/checkout', 'country' => 'France'], 3400);
        $this->record('s2', 'v2', 'pageview', ['path' => '/before'], 9 * 86400);
        $this->record('s2', 'v2', 'purchase', ['_ml_revenue' => 5], 8 * 86400);

        $revenue = $this->analytics('7d')->revenue();

        $this->assertSame([['revenue' => 30.0, 'name' => 'launch', 'orders' => 1]], $revenue['breakdowns']['campaigns']);
        $this->assertSame('Email', $revenue['breakdowns']['channels'][0]['name']);
        $this->assertSame('/blog', $revenue['breakdowns']['landing_pages'][0]['name']);
        $this->assertSame('France', $revenue['breakdowns']['countries'][0]['name']);
        $this->assertSame(5.0, $revenue['summary']['previous']['revenue']);
    }

    public function testRevenueOverviewSetsOrdersBesideTheirSlotSourceAndCountry(): void
    {
        $this->record('s1', 'v1', 'pageview', ['path' => '/', 'referrer' => 'https://news.ycombinator.com/item'], 3 * 86400);
        $this->record('s1', 'v1', 'purchase', ['_ml_revenue' => 30, 'country' => 'France'], 3 * 86400 - 60);
        $this->record('s1', 'v1', 'purchase', ['_ml_revenue' => 10, 'country' => 'France'], 3 * 86400 - 120);
        $this->record('s2', 'v2', 'pageview', ['path' => '/'], 600);
        $this->record('s2', 'v2', 'purchase', ['_ml_revenue' => 5, 'country' => 'Spain'], 500);
        $this->record('s3', 'v3', 'pageview', ['path' => '/'], 400);

        $analytics = $this->analytics('7d');
        $slots = $analytics->timeseries();
        $revenue = $analytics->revenueOverview($slots);

        $this->assertNotNull($revenue);
        $this->assertSame(45.0, $revenue['revenue']);
        $this->assertSame(3, $revenue['orders']);
        $this->assertSame(2, $revenue['buyers']);
        $this->assertCount(count($slots), $revenue['slots']);
        $paid = array_values(array_filter($revenue['slots'], static fn(array $slot): bool => $slot['orders'] > 0));
        $this->assertSame([['revenue' => 40.0, 'orders' => 2, 'buyers' => 1], ['revenue' => 5.0, 'orders' => 1, 'buyers' => 1]], $paid);
        $sources = array_column($revenue['sources'], null, 'id');
        $this->assertSame(['revenue' => 5.0, 'sessions' => 1, 'id' => 'direct', 'orders' => 1], $sources['direct']);
        $this->assertSame(1, $sources[array_key_first(array_diff_key($sources, ['direct' => 1]))]['sessions'], 'Two orders in one visit.');
        $this->assertSame(['revenue' => 40.0, 'buyers' => 1, 'name' => 'France', 'orders' => 2], $revenue['countries'][0]);
    }

    public function testTimeseriesCountsReturningVisitorsPerSlot(): void
    {
        $this->record('before', 'v1', 'pageview', ['path' => '/'], 9 * 86400);
        $this->record('again', 'v1', 'pageview', ['path' => '/'], 3 * 86400);
        $this->record('first', 'v2', 'pageview', ['path' => '/'], 3 * 86400);
        $this->record('once', 'v3', 'pageview', ['path' => '/'], 3 * 86400);

        $slots = array_values(array_filter($this->analytics('7d')->timeseries(), static fn(array $slot): bool => $slot['visitors'] > 0));

        $this->assertCount(1, $slots);
        $this->assertSame(3, $slots[0]['visitors']);
        $this->assertSame(1, $slots[0]['returning_visitors'], 'Only v1 had come before.');
    }

    public function testDeletingAnOrderRemovesItsReloadedCopiesButNotTheVisit(): void
    {
        $this->record('s1', 'v1', 'pageview', ['path' => '/'], 3600);
        $this->record('s1', 'v1', 'purchase', ['_ml_revenue' => 40, 'order_id' => 1042], 3500);
        $this->record('s1', 'v1', 'purchase', ['_ml_revenue' => 40, 'order_id' => '1042'], 3400);
        $this->record('s2', 'v2', 'purchase', ['_ml_revenue' => 15], 1800);

        $latest = $this->analytics('7d')->revenue()['latest'];
        $this->assertCount(2, $latest);
        $db = Connections::forSite('test_site');

        $this->assertSame(2, Orders::delete($db, $latest[1]['id']), 'Both copies of order 1042.');
        $this->assertSame(0, Orders::delete($db, $latest[1]['id']));
        $this->assertSame(15.0, $this->analytics('7d')->revenue()['summary']['revenue']);
        $this->assertSame(1, $this->analytics('7d')->summary()['pageviews'], 'The visit stays.');
    }

    public function testRevenueOverviewIsNullWithoutOrders(): void
    {
        $this->record('s1', 'v1', 'pageview', ['path' => '/'], 600);

        $analytics = $this->analytics('7d');
        $this->assertNull($analytics->revenueOverview($analytics->timeseries()));
    }

    private function analytics(string $range): SiteAnalytics
    {
        return SiteAnalytics::open('test_site', Period::from($range, now: $this->now));
    }

    /** Stores an event the way track.php does, `$secondsAgo` before now. */
    private function record(string $sessionId, string $visitorId, string $name, array $data, int $secondsAgo): void
    {
        $stmt = Connections::forSite('test_site')->prepare('INSERT INTO user_activity (session_id, visitor_id, action, timestamp) VALUES (:session, :visitor, :action, :timestamp)');
        $stmt->bindValue(':session', $sessionId, SQLITE3_TEXT);
        $stmt->bindValue(':visitor', $visitorId, SQLITE3_TEXT);
        $stmt->bindValue(':action', (string) json_encode(['name' => $name, 'data' => $data]), SQLITE3_TEXT);
        $stmt->bindValue(':timestamp', gmdate('Y-m-d H:i:s', $this->now - $secondsAgo), SQLITE3_TEXT);
        $stmt->execute();
    }

    private function recordBot(string $reason, string $userAgent, string $ip, int $secondsAgo, ?string $country = null): void
    {
        $stmt = Connections::forSite('test_site')->prepare('INSERT INTO bot_activity (reason, user_agent, origin, ip_hash, country_code, timestamp) VALUES (:reason, :ua, :origin, :ip, :country, :timestamp)');
        $stmt->bindValue(':country', $country, $country === null ? SQLITE3_NULL : SQLITE3_TEXT);
        $stmt->bindValue(':reason', $reason, SQLITE3_TEXT);
        $stmt->bindValue(':ua', $userAgent, SQLITE3_TEXT);
        $stmt->bindValue(':origin', 'example.com', SQLITE3_TEXT);
        $stmt->bindValue(':ip', $ip, SQLITE3_TEXT);
        $stmt->bindValue(':timestamp', gmdate('Y-m-d H:i:s', $this->now - $secondsAgo), SQLITE3_TEXT);
        $stmt->execute();
    }
}
