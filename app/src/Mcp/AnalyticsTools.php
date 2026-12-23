<?php

declare(strict_types=1);

namespace Petitstats\Mcp;

use Closure;
use InvalidArgumentException;
use Petitstats\Analytics\AnalyticsFilters;
use Petitstats\Analytics\Annotations;
use Petitstats\Analytics\PagePattern;
use Petitstats\Analytics\Period;
use Petitstats\Analytics\SavedFunnels;
use Petitstats\Analytics\SiteAnalytics;
use Petitstats\Database\Connections;
use Petitstats\Database\DatabaseConnection;
use Petitstats\Sites\SiteRegistry;

/**
 * The analytics exposed to AI assistants over MCP.
 *
 * Every report tool shares the same `site_id`, period and filter arguments and
 * reads its numbers from SiteAnalytics: exposing a new report is one more
 * entry in all(). create_funnel, update_funnel and create_annotation are the
 * only tools that write; McpServer runs them for connections allowed to edit,
 * and none of them deletes anything. The tools with a
 * chart point to CHARTS, the page assistants supporting MCP Apps display.
 */
final class AnalyticsTools
{
    private const ACQUISITION_REPORTS = ['channels', 'sources', 'mediums', 'campaigns', 'contents', 'terms', 'landing_pages', 'exit_pages'];
    private const FILTER_DIMENSIONS = ['page', 'referrer', 'browser', 'os', 'device', 'country', 'event'];
    private const PATTERN_HELP = '"*" stands for any characters, "/" included: "/blog/*" is every page under /blog/ (not /blog itself), "/products/*/reviews" the reviews page of each product. Without "*", only the exact path matches.';
    private const CHARTS = 'ui://petitstats/charts.html';
    private const REVENUE_INTERVALS = ['day', 'week'];

    /** @return list<Tool> */
    public static function all(): array
    {
        $limit = ['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 10, 'description' => 'Maximum number of rows to return.']];
        $page = ['type' => 'string', 'description' => 'Page path. ' . self::PATTERN_HELP];
        $event = ['type' => 'string', 'description' => 'Exact event name.'];
        $entryOnly = ['type' => 'boolean', 'default' => false, 'description' => 'First step only, when it is a page: only count the visits that started on it (their landing page).'];
        $step = ['type' => 'object', 'properties' => ['page' => $page, 'event' => $event, 'entry_only' => $entryOnly], 'additionalProperties' => false];
        $exit = ['type' => 'object', 'properties' => ['page' => $page, 'event' => $event], 'additionalProperties' => false];
        $example = 'e.g. [{"page": "/blog/*", "entry_only": true}, {"page": "/pricing"}, {"event": "Signup"}]';

        return [
            new Tool(
                'list_sites',
                'List websites',
                'Lists the websites tracked by this Petitstats instance. Call it first: every other tool takes one of these site_id values.',
                [],
                [],
                static fn(): array => ['sites' => array_map(static fn(array $site): array => [
                    'site_id' => $site['id'],
                    'name' => $site['name'] ?? $site['id'],
                    'domain' => $site['domain'] ?? '',
                ], SiteRegistry::all())],
            ),
            self::report(
                'get_overview',
                'Traffic overview',
                'Visitors, returning visitors (seen in an earlier visit, within the same calendar month at most), visits, pageviews, events, bounce rate (%), average visit duration (seconds) and visitors active in the last 5 minutes. A visit ends after 30 minutes without activity, so one visitor can have several visits. Each metric comes with the value of the previous period of the same length, the absolute change and the change in percent (null when there is no previous value to compare with).',
                static fn(SiteAnalytics $analytics): array => ['summary' => self::overview($analytics->summary())],
            ),
            self::report(
                'get_timeseries',
                'Traffic over time',
                'Pageviews, visits, visitors and events per hour (periods up to 2 days), per day, or per week (periods over a year), with the pageviews and unique visitors of the whole period.',
                static fn(SiteAnalytics $analytics): array => [
                    // Unique visitors of the period: a visitor seen on several days counts once, unlike the sum of the days.
                    'totals' => array_intersect_key($analytics->summary(), array_flip(['pageviews', 'visitors'])),
                    'timeseries' => array_map(
                        static fn(array $slot): array => ['date' => $slot['full_label']] + array_intersect_key($slot, array_flip(['timestamp', 'pageviews', 'sessions', 'visitors', 'events'])),
                        $analytics->timeseries(),
                    ),
                ],
                view: self::CHARTS,
            ),
            self::report(
                'get_top_pages',
                'Top pages',
                'Most viewed pages with their views, unique visitors and share of all pageviews. Use search to find pages beyond the top ones, such as every page under /blog.',
                static fn(SiteAnalytics $analytics, array $args): array => ['pages' => $analytics->topPages(self::limit($args), self::text($args, 'search'))],
                ['search' => ['type' => 'string', 'description' => 'Only pages whose path contains this text, case-insensitive (e.g. "/blog").']] + $limit,
            ),
            self::report(
                'get_top_referrers',
                'Top referrers',
                'Websites sending traffic, by visits, each visit counted once from its first page ("Direct / None" when there is no referrer). The website\'s own domains are excluded.',
                static fn(SiteAnalytics $analytics, array $args): array => ['referrers' => $analytics->topReferrers(self::limit($args))],
                $limit,
            ),
            self::report(
                'get_top_events',
                'Top custom events',
                'Custom events (everything except pageviews) by number of occurrences. Use search to find events by name, such as every event containing "error". Then call get_event_details for one event.',
                static fn(SiteAnalytics $analytics, array $args): array => ['events' => $analytics->topEvents(self::limit($args), self::text($args, 'search'))],
                ['search' => ['type' => 'string', 'description' => 'Only events whose name contains this text, case-insensitive (e.g. "error").']] + $limit,
            ),
            self::report(
                'get_event_details',
                'Event details',
                'One custom event in detail: occurrences, unique visitors and visits, its evolution over the period, the pages where it fires, and the most frequent values of its own properties (the data the website sent with it, such as an error reason or a plan name). Use the exact event name from get_top_events.',
                static function (SiteAnalytics $analytics, array $args): array {
                    $event = self::text($args, 'event') ?? throw new InvalidArgumentException('event is required: use a name from get_top_events.');
                    return $analytics->eventDetails($event, self::text($args, 'property'), self::limit($args));
                },
                [
                    'event' => ['type' => 'string', 'description' => 'Exact event name.'],
                    'property' => ['type' => 'string', 'description' => 'Only break down this property.'],
                ] + $limit,
                ['event'],
            ),
            self::report(
                'get_funnel',
                'Funnel conversion',
                'How many visits go through ordered steps (pages or custom events), and the conversion between them. A page can group several with "*", such as "/blog/*": matched_pages then tells how many pages of the website it stands for, so 0 means the path is wrong rather than without traffic. Pass steps for any funnel, or the name of a funnel saved in the dashboard. Without either, lists the saved funnels, goals and journeys with their id.',
                static fn(SiteAnalytics $analytics, array $args): array => self::funnel($analytics, $args),
                [
                    'steps' => [
                        'type' => 'array',
                        'minItems' => 1,
                        'maxItems' => 12,
                        'description' => 'Steps in order, each a page or an exact event name, ' . $example . '.',
                        'items' => $step,
                    ],
                    'funnel' => ['type' => 'string', 'description' => 'Name of a funnel saved in the dashboard.'],
                ],
                view: self::CHARTS,
            ),
            self::report(
                'get_countries',
                'Visitors by country',
                'Unique visitors per country, with their share of all visitors.',
                static fn(SiteAnalytics $analytics, array $args): array => ['countries' => $analytics->countries(self::limit($args))],
                $limit,
            ),
            self::report(
                'get_environment',
                'Browsers, operating systems and devices',
                'Unique visitors per browser, operating system or device type. A visitor using several values is counted once for each.',
                static function (SiteAnalytics $analytics, array $args): array {
                    $dimension = self::choice($args, 'dimension', SiteAnalytics::ENVIRONMENT_FIELDS);
                    return ['dimension' => $dimension, 'values' => $analytics->environment($dimension, self::limit($args))];
                },
                ['dimension' => ['type' => 'string', 'enum' => SiteAnalytics::ENVIRONMENT_FIELDS]] + $limit,
                ['dimension'],
            ),
            self::report(
                'get_acquisition',
                'Acquisition',
                'Visits per marketing channel, source, UTM medium/campaign/content/term, landing page or exit page. Each visit is attributed from its first pageview.',
                static function (SiteAnalytics $analytics, array $args): array {
                    $report = self::choice($args, 'report', self::ACQUISITION_REPORTS);
                    return ['report' => $report, 'values' => array_slice($analytics->acquisition()[$report], 0, self::limit($args))];
                },
                ['report' => ['type' => 'string', 'enum' => self::ACQUISITION_REPORTS]] + $limit,
                ['report'],
            ),
            self::report(
                'get_revenue',
                'Revenue',
                'Money brought in by the payments the website sends with petitstats.revenue(): revenue, payments, average payment, paying visitors, conversion rate (% of visitors who paid) and revenue per visitor, each with the value of the previous period, the absolute change and the change in percent. Amounts are added up in the currency of most payments, and payments sent without a currency count in it; by_currency gives the total of each currency on its own. Then revenue and payments per event (such as purchase or subscription), per product (the product property sent with the payment) and per day or week (UTC, weeks start on Monday). An order_id is counted once. Call list_revenue_events for the payments themselves.',
                static fn(SiteAnalytics $analytics, array $args): array => self::revenue($analytics->revenueDetails(
                    isset($args['interval']) ? self::choice($args, 'interval', self::REVENUE_INTERVALS) : null,
                    self::limit($args),
                )),
                ['interval' => ['type' => 'string', 'enum' => self::REVENUE_INTERVALS, 'description' => 'Revenue per day or per week. Defaults to days for periods up to 92 days, weeks beyond.']] + $limit,
            ),
            self::report(
                'list_revenue_events',
                'Payments',
                'Every payment of the period, newest first, in any currency: when it was made (UTC), its event, amount, currency (null when the website sent none), order_id, product, the page it was sent from, the source and channel of the visit it was made in (null for a visit without a pageview), the country, and the visit_id to read that visit with get_sessions. An order_id is listed once. Page through with offset: next_offset is null on the last page.',
                static function (SiteAnalytics $analytics, array $args): array {
                    $limit = max(1, min(100, (int) ($args['limit'] ?? 50)));
                    $offset = max(0, (int) ($args['offset'] ?? 0));
                    $page = $analytics->payments($limit, $offset);
                    $next = $offset + count($page['payments']);
                    return ['total' => $page['total'], 'offset' => $offset, 'next_offset' => $next < $page['total'] ? $next : null, 'payments' => $page['payments']];
                },
                [
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50, 'description' => 'Maximum number of payments to return.'],
                    'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Number of payments to skip, from next_offset of the previous page.'],
                ],
            ),
            self::report(
                'get_sessions',
                'Visits',
                'Individual anonymous visits, newest first: when they started, how long they lasted, where the visitor came from, their country and device, and every page they viewed and event they triggered, in order, with the events\' properties. visit_number tells a returning visitor apart (2 for their second visit). Visitors are recognised for a calendar month at most and no IP address is ever stored. Pass visit_id to read one visit in full.',
                static function (SiteAnalytics $analytics, array $args): array {
                    $visitId = self::text($args, 'visit_id');
                    if ($visitId === null) {
                        return ['visits' => $analytics->latestVisits(min(50, self::limit($args)))];
                    }
                    return ['visit' => $analytics->visit($visitId) ?? throw new InvalidArgumentException('No visit has the ID "' . $visitId . '": use a visit_id from get_sessions.')];
                },
                [
                    'visit_id' => ['type' => 'string', 'description' => 'One visit to read in full, from a previous get_sessions answer.'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10, 'description' => 'Maximum number of visits to return.'],
                ],
            ),
            self::report(
                'get_journey',
                'Journey between two steps',
                'The paths visits took from an entry step to an exit step (each a page or a custom event): how many visits went through the entry, how many then reached the exit, and the most common paths from the entry to the exit (the 3 most common next steps at each point, long paths being shortened in their middle). A page can group several with "*", such as "/blog/*". Pass entry and exit, or the name of a journey saved in the dashboard. Without either, lists the saved journeys with their id.',
                static fn(SiteAnalytics $analytics, array $args): array => self::journey($analytics, $args),
                [
                    'entry' => ['description' => 'A page or an exact event name, e.g. {"page": "/"}, or {"page": "/blog/*", "entry_only": true} for the visits that started there.'] + $step,
                    'exit' => ['description' => 'A page or an exact event name, e.g. {"event": "Signup"}.'] + $exit,
                    'journey' => ['type' => 'string', 'description' => 'Name of a journey saved in the dashboard.'],
                ],
            ),
            self::report(
                'get_blocked_traffic',
                'Blocked traffic',
                'Requests kept out of the analytics: bots and crawlers by category (search engines, AI crawlers, monitoring, scripts...) with the named robots that sent them, the reasons they were rejected and the websites they targeted, plus internal traffic and visitors who left without interacting. Filters do not apply to it.',
                static fn(SiteAnalytics $analytics, array $args): array => self::blockedTraffic($analytics->botActivity(), self::limit($args)),
                $limit,
            ),
            self::report(
                'preview_funnel',
                'Preview a funnel, goal or journey',
                'Shows how a new or edited funnel, goal or journey converts over the period, without saving anything. Call it before create_funnel or update_funnel, with the same arguments, so the user can check the steps and the numbers. Assistants that display charts show it with a Save button: if the user saves from there, do not save it again. Otherwise, save it with create_funnel or update_funnel once the user approves.',
                static fn(SiteAnalytics $analytics, array $args): array => self::preview($analytics, $args),
                [
                    'id' => ['type' => 'integer', 'description' => 'ID of the saved funnel, goal or journey being edited. Leave it out for a new one.'],
                    'kind' => ['type' => 'string', 'enum' => SavedFunnels::KINDS, 'default' => 'funnel', 'description' => 'Kind of a new one: an edited one keeps its kind.'],
                    'name' => ['type' => 'string', 'maxLength' => 80, 'description' => 'Name shown in the dashboard, e.g. "Pricing to signup".'],
                    'steps' => ['type' => 'array', 'minItems' => 1, 'maxItems' => SavedFunnels::MAX_STEPS, 'items' => $step, 'description' => 'Steps in order, ' . $example . '. One step for a goal, the entry then the exit for a journey.'],
                ],
                view: self::CHARTS,
            ),
            self::report(
                'get_annotations',
                'Chart notes',
                'Notes pinned to the traffic chart in the period, oldest first: when something happened that may explain the traffic, such as a post on a social network, a newsletter or a release, with its network, link and text. Read them next to get_timeseries to explain a peak. Filters do not apply to them.',
                static fn(SiteAnalytics $analytics): array => ['annotations' => self::annotations($analytics)],
            ),
            self::write(
                'create_funnel',
                'Create a funnel, goal or journey',
                'Saves a new funnel, goal or journey in the dashboard, where it then appears on the Funnels page for everyone in this workspace. A funnel has 1 to 12 steps in order, a goal exactly one (the action that marks success, such as a signup), a journey exactly two (its entry, then its exit). Each step is a page path, which can group several pages with "*" such as "/blog/*", or an exact event name: check them with get_top_pages and get_top_events, then show the result to the user with preview_funnel. Names are unique on a website. Only works when the user allowed this connection to edit.',
                [
                    'kind' => ['type' => 'string', 'enum' => SavedFunnels::KINDS, 'default' => 'funnel'],
                    'name' => ['type' => 'string', 'maxLength' => 80, 'description' => 'Name shown in the dashboard, e.g. "Pricing to signup".'],
                    'steps' => ['type' => 'array', 'minItems' => 1, 'maxItems' => SavedFunnels::MAX_STEPS, 'items' => $step, 'description' => 'Steps in order, ' . $example . '. One step for a goal, the entry then the exit for a journey.'],
                ],
                ['name', 'steps'],
                static function (DatabaseConnection $db, string $siteId, array $args): array {
                    $funnel = self::newFunnel(self::savedFunnels($db, $siteId), $args);
                    return self::savedFunnel(['id' => SavedFunnels::save($db, null, $funnel['name'], $funnel['kind'], $funnel['steps'])] + $funnel);
                },
            ),
            self::write(
                'update_funnel',
                'Edit a funnel, goal or journey',
                'Renames a saved funnel, goal or journey, or replaces its steps (all of them, in order). Its kind stays the same. Get its id from get_funnel or get_journey called without steps, or from create_funnel, and show the changes to the user with preview_funnel first. Only works when the user allowed this connection to edit. Nothing can be deleted.',
                [
                    'id' => ['type' => 'integer', 'description' => 'ID of the saved funnel, goal or journey.'],
                    'name' => ['type' => 'string', 'maxLength' => 80, 'description' => 'New name.'],
                    'steps' => ['type' => 'array', 'minItems' => 1, 'maxItems' => SavedFunnels::MAX_STEPS, 'items' => $step, 'description' => 'New steps in order, ' . $example . '. One step for a goal, the entry then the exit for a journey.'],
                ],
                ['id'],
                static function (DatabaseConnection $db, string $siteId, array $args): array {
                    $funnel = self::editedFunnel(self::savedFunnels($db, $siteId), $args);
                    SavedFunnels::save($db, $funnel['id'], $funnel['name'], $funnel['kind'], $funnel['steps']);
                    return self::savedFunnel($funnel);
                },
            ),
            self::write(
                'create_annotation',
                'Pin a note to the traffic chart',
                'Pins a note to the traffic chart of the dashboard, for everyone in this workspace: something that happened and may explain the traffic, such as a post on a social network, a newsletter or a release. It needs a link, a short text, or both. Check the existing ones with get_annotations first so the same note is not added twice, and tell the user what you pinned. Only works when the user allowed this connection to edit. Notes cannot be changed or deleted from here: the user does it in the dashboard.',
                [
                    'occurred_at' => ['type' => 'string', 'description' => 'When it happened, in UTC: "YYYY-MM-DD HH:MM", "YYYY-MM-DDTHH:MM:SSZ" or just "YYYY-MM-DD". Defaults to now.'],
                    'network' => ['type' => 'string', 'enum' => Annotations::NETWORKS, 'default' => 'other', 'description' => 'Where it happened, which picks the icon drawn on the chart.'],
                    'url' => ['type' => 'string', 'maxLength' => Annotations::MAX_URL, 'description' => 'Link to the post, newsletter or page, e.g. "https://www.linkedin.com/posts/...".'],
                    'note' => ['type' => 'string', 'maxLength' => Annotations::MAX_NOTE, 'description' => 'Short text shown on the chart, e.g. "Launch post on LinkedIn".'],
                ],
                [],
                static function (DatabaseConnection $db, string $siteId, array $args): array {
                    $network = isset($args['network']) ? self::choice($args, 'network', Annotations::NETWORKS) : 'other';
                    $id = Annotations::save($db, null, self::annotationDate($args), $network, self::text($args, 'url') ?? '', self::text($args, 'note') ?? '');
                    $saved = array_values(array_filter(Annotations::all($db), static fn(array $note): bool => $note['id'] === $id));
                    return self::annotation($saved[0]);
                },
            ),
        ];
    }

    /**
     * A tool saving something on one website: a funnel, goal or journey, or a
     * chart note. The handler gets the website's database and ID, and returns
     * what it saved.
     *
     * @param Closure(DatabaseConnection, string, array<string, mixed>): array<string, mixed> $save
     * @param array<string, array<string, mixed>> $properties arguments added to site_id
     * @param list<string> $required
     */
    private static function write(string $name, string $title, string $description, array $properties, array $required, Closure $save): Tool
    {
        $siteProperty = ['site_id' => self::sharedProperties()['site_id']];
        return new Tool($name, $title, $description, $siteProperty + $properties, $required, static function (array $args) use ($save): array {
            $siteId = SiteRegistry::requireId(self::siteId($args));
            return ['site_id' => $siteId, 'saved' => $save(Connections::forSite($siteId), $siteId, $args)];
        }, true);
    }

    /** @return list<array{id: int, name: string, kind: string, steps: list<array<string, mixed>>}> */
    private static function savedFunnels(DatabaseConnection $db, string $siteId): array
    {
        return (new SiteAnalytics($db, $siteId, Period::from('7d')))->savedFunnels();
    }

    /** @param array{id: int, name: string, kind: string, steps: list<array<string, mixed>>} $funnel */
    private static function savedFunnel(array $funnel): array
    {
        return ['id' => $funnel['id'], 'name' => $funnel['name'], 'kind' => $funnel['kind'], 'steps' => array_map(static fn(array $step): string => self::describeSavedStep($step), $funnel['steps'])];
    }

    /** The chart notes of the period, oldest first. */
    private static function annotations(SiteAnalytics $analytics): array
    {
        $inPeriod = array_filter(
            Annotations::all(Connections::forSite($analytics->siteId)),
            static fn(array $note): bool => $note['timestamp'] >= $analytics->period->start && $note['timestamp'] <= $analytics->period->end,
        );
        return array_values(array_map([self::class, 'annotation'], $inPeriod));
    }

    /** @param array{id: int, timestamp: int, network: string, url: string, note: string} $note */
    private static function annotation(array $note): array
    {
        return ['id' => $note['id'], 'occurred_at' => gmdate('c', $note['timestamp']), 'network' => $note['network'], 'url' => $note['url'], 'note' => $note['note']];
    }

    /**
     * When a new note happened, as Annotations stores it: UTC, with or without a
     * time, an ISO "Z" or "+00:00" suffix, or now when it is left out.
     */
    private static function annotationDate(array $args): string
    {
        $value = self::text($args, 'occurred_at');
        if ($value === null) {
            return gmdate('Y-m-d H:i:s');
        }
        $value = (string) preg_replace('/(Z|[+-]00:?00)$/i', '', $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value . ' 00:00';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $value)) {
            throw new InvalidArgumentException('occurred_at must be a UTC date and time such as "2026-12-10 09:30", "2026-12-10T09:30:00Z" or "2026-12-10".');
        }
        return $value;
    }

    /**
     * A tool reporting on one website over one period.
     *
     * @param Closure(SiteAnalytics, array<string, mixed>): array<string, mixed> $report
     * @param array<string, array<string, mixed>> $properties arguments added to the shared ones
     * @param list<string> $required
     * @param ?string $view the page showing the result, such as CHARTS
     */
    private static function report(string $name, string $title, string $description, Closure $report, array $properties = [], array $required = [], ?string $view = null): Tool
    {
        return new Tool($name, $title, $description, self::sharedProperties() + $properties, $required, static function (array $args) use ($report): array {
            $analytics = SiteAnalytics::open(self::siteId($args), self::period($args), self::filters($args));
            return [
                'site_id' => $analytics->siteId,
                'period' => ['range' => $analytics->period->range, 'start' => gmdate('c', $analytics->period->start), 'end' => gmdate('c', $analytics->period->end)],
            ] + $report($analytics, $args);
        }, view: $view);
    }

    /** @return array<string, array<string, mixed>> */
    private static function sharedProperties(): array
    {
        $values = ['type' => 'array', 'items' => ['type' => 'string']];
        return [
            'site_id' => ['type' => 'string', 'description' => 'Website ID from list_sites. Optional when the instance tracks a single website.'],
            'range' => ['type' => 'string', 'enum' => Period::RANGES, 'default' => '7d', 'description' => 'Period ending now ("6m" is 180 days), or "custom" with from/to.'],
            'from' => ['type' => 'string', 'format' => 'date', 'description' => 'First day (YYYY-MM-DD, UTC) of a custom period.'],
            'to' => ['type' => 'string', 'format' => 'date', 'description' => 'Last day (YYYY-MM-DD, UTC) of a custom period, included.'],
            'filters' => [
                'type' => 'object',
                'description' => 'Only count visits that viewed a matching page, or for "event" that triggered one of these events (exact names). Values of one dimension are combined with OR, dimensions with AND. Referrers are domains such as "google.com" or "direct".',
                'properties' => ['page' => $values + ['description' => 'Page paths, e.g. ["/blog/*"]. ' . self::PATTERN_HELP]] + array_fill_keys(self::FILTER_DIMENSIONS, $values),
                'additionalProperties' => false,
            ],
        ];
    }

    private static function siteId(array $args): string
    {
        if (isset($args['site_id']) && is_string($args['site_id']) && $args['site_id'] !== '') {
            return $args['site_id'];
        }
        $sites = SiteRegistry::all();
        if (count($sites) === 1) {
            return (string) $sites[0]['id'];
        }
        throw new InvalidArgumentException('site_id is required: call list_sites to get the available websites.');
    }

    private static function period(array $args): Period
    {
        $range = $args['range'] ?? '7d';
        if (!is_string($range) || !in_array($range, Period::RANGES, true)) {
            throw new InvalidArgumentException('range must be one of: ' . implode(', ', Period::RANGES) . '.');
        }
        foreach (['from', 'to'] as $key) {
            if (isset($args[$key]) && (!is_string($args[$key]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $args[$key]))) {
                throw new InvalidArgumentException("{$key} must be a date formatted as YYYY-MM-DD.");
            }
        }
        if ($range === 'custom' && (empty($args['from']) || empty($args['to']))) {
            throw new InvalidArgumentException('A custom range needs both from and to.');
        }
        return Period::from($range, $args['from'] ?? null, $args['to'] ?? null);
    }

    /** @return array<string, string[]> */
    private static function filters(array $args): array
    {
        $filters = is_array($args['filters'] ?? null) ? $args['filters'] : [];
        $query = [];
        foreach (self::FILTER_DIMENSIONS as $dimension) {
            if (isset($filters[$dimension])) {
                $query['filter_' . $dimension] = $filters[$dimension];
            }
        }
        return AnalyticsFilters::fromRequest($query);
    }

    private static function limit(array $args): int
    {
        return max(1, min(100, (int) ($args['limit'] ?? 10)));
    }

    /** A non-empty string argument, or null. */
    private static function text(array $args, string $key): ?string
    {
        $value = $args[$key] ?? null;
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Reshapes the summary for an assistant: plain numbers, visits only, and for
     * every metric its previous value, its absolute change and its change in percent.
     */
    private static function overview(array $summary): array
    {
        $current = [
            'visitors' => $summary['visitors'],
            'returning_visitors' => $summary['returning_visitors'],
            'visits' => $summary['sessions'],
            'pageviews' => $summary['pageviews'],
            'events' => $summary['events'],
            'bounce_rate' => $summary['bounce_rate'],
            'avg_duration_seconds' => $summary['avg_duration_seconds'],
        ];
        $previous = $summary['previous'] === null ? null : ['visits' => $summary['previous']['sessions']] + $summary['previous'];
        return self::compared($current, $previous) + ['live_visitors' => ['value' => $summary['live_visitors']]];
    }

    /**
     * Every metric with its previous value, its absolute change and its change in percent.
     *
     * @param array<string, int|float> $current
     * @param ?array<string, int|float> $previous
     * @param int $precision decimals of the change: 2 for amounts of money
     */
    private static function compared(array $current, ?array $previous, int $precision = 1): array
    {
        $metrics = [];
        foreach ($current as $name => $value) {
            $before = $previous[$name] ?? null;
            $metrics[$name] = ['value' => $value, 'previous' => $before];
            if ($before !== null) {
                $metrics[$name]['change'] = round($value - $before, $precision);
                $metrics[$name]['change_percent'] = $before == 0 ? null : round(($value - $before) / $before * 100, 1);
            }
        }
        return $metrics;
    }

    /** RevenueReport::details() named for an assistant, the totals compared with the previous period. */
    private static function revenue(array $revenue): array
    {
        $totals = static fn(array $totals): array => [
            'revenue' => $totals['revenue'],
            'payments' => $totals['orders'],
            'average_payment' => $totals['average_order'],
            'paying_visitors' => $totals['buyers'],
            'conversion_rate' => $totals['conversion_rate'],
            'revenue_per_visitor' => $totals['revenue_per_visitor'],
        ];
        return [
            'currency' => $revenue['currency'],
            'summary' => self::compared($totals($revenue['current']), $revenue['previous'] === null ? null : $totals($revenue['previous']), 2),
            'by_currency' => $revenue['by_currency'],
            'by_event' => $revenue['by_event'],
            'by_product' => $revenue['by_product'],
            'interval' => $revenue['interval'],
            'timeseries' => $revenue['timeseries'],
        ];
    }

    /** Conversion through ad-hoc or saved funnel steps; the saved funnels when neither is given. */
    private static function funnel(SiteAnalytics $analytics, array $args): array
    {
        $saved = $analytics->savedFunnels();
        $name = self::text($args, 'funnel');
        if ($name !== null) {
            $match = array_values(array_filter($saved, static fn(array $funnel): bool => strcasecmp($funnel['name'], $name) === 0));
            if ($match === []) {
                throw new InvalidArgumentException('No saved funnel is named "' . $name . '". Saved funnels: ' . (implode(', ', array_column($saved, 'name')) ?: 'none') . '.');
            }
            return ['funnel' => $match[0]['name'], 'steps' => self::conversion($analytics, $match[0]['steps'])];
        }
        if (!isset($args['steps'])) {
            return ['saved_funnels' => array_map(static fn(array $funnel): array => [
                'id' => $funnel['id'],
                'name' => $funnel['name'],
                'kind' => $funnel['kind'],
                'steps' => array_map(static fn(array $step): string => self::describeSavedStep($step), $funnel['steps']),
            ], $saved)];
        }
        return ['steps' => self::conversion($analytics, self::funnelSteps($args['steps']))];
    }

    /**
     * A new or edited funnel, goal or journey, as create_funnel or update_funnel
     * would save it, with its conversion. `preview` holds the arguments that
     * save it, used by the Save button of the chart.
     */
    private static function preview(SiteAnalytics $analytics, array $args): array
    {
        $saved = $analytics->savedFunnels();
        $funnel = isset($args['id']) ? self::editedFunnel($saved, $args) : ['id' => null] + self::newFunnel($saved, $args);
        return [
            'preview' => [
                'id' => $funnel['id'],
                'kind' => $funnel['kind'],
                'name' => $funnel['name'],
                'steps' => array_map(static fn(array $step): array => ($step['type'] === 'pageview' ? ['page' => $step['value']] : ['event' => $step['value']]) + (empty($step['entry_only']) ? [] : ['entry_only' => true]), $funnel['steps']),
            ],
            'steps' => self::conversion($analytics, $funnel['steps']),
        ];
    }

    /**
     * Visits reaching each step, and the conversion from the previous and the first step.
     *
     * @param list<array{type: string, value: string, entry_only?: bool}> $steps
     */
    private static function conversion(SiteAnalytics $analytics, array $steps): array
    {
        $progress = $analytics->funnelProgress($steps);
        $first = $progress[0] ?? 0;
        $rows = [];
        foreach ($steps as $i => $step) {
            $previous = $i === 0 ? $first : $progress[$i - 1];
            $rows[] = [
                'step' => self::describeStep($step),
                ...self::stepDetails($analytics, $step),
                'visits' => $progress[$i],
                'conversion_from_previous' => $previous > 0 ? round($progress[$i] / $previous * 100, 1) : 0,
                'conversion_from_first' => $first > 0 ? round($progress[$i] / $first * 100, 1) : 0,
            ];
        }
        return $rows;
    }

    /** The paths between a journey's entry and exit; the saved journeys when neither is given. */
    private static function journey(SiteAnalytics $analytics, array $args): array
    {
        $saved = array_values(array_filter($analytics->savedFunnels(), static fn(array $funnel): bool => $funnel['kind'] === 'journey'));
        $name = self::text($args, 'journey');
        if ($name !== null) {
            $match = array_values(array_filter($saved, static fn(array $journey): bool => strcasecmp($journey['name'], $name) === 0));
            if ($match === []) {
                throw new InvalidArgumentException('No saved journey is named "' . $name . '". Saved journeys: ' . (implode(', ', array_column($saved, 'name')) ?: 'none') . '.');
            }
            $steps = array_slice($match[0]['steps'], 0, 2);
        } elseif (isset($args['entry']) || isset($args['exit'])) {
            $steps = self::funnelSteps([$args['entry'] ?? null, $args['exit'] ?? null]);
        } else {
            return ['saved_journeys' => array_map(static fn(array $journey): array => [
                'id' => $journey['id'],
                'name' => $journey['name'],
                'entry' => self::describeSavedStep($journey['steps'][0] ?? []),
                'exit' => self::describeStep($journey['steps'][1] ?? []),
            ], $saved)];
        }

        $journey = $analytics->journey($steps);
        // Every branch of the tree stops at the exit: a step without a next one is where a path completed.
        $paths = [];
        $walk = static function (array $node, array $path) use (&$walk, &$paths): void {
            foreach ($node['children'] ?? [] as $child) {
                $next = [...$path, self::describeStep($child)];
                if ($child['children'] === []) {
                    $paths[] = ['steps' => $next, 'visits' => $child['count']];
                } else {
                    $walk($child, $next);
                }
            }
        };
        $walk($journey['tree'], []);
        usort($paths, static fn(array $a, array $b): int => $b['visits'] <=> $a['visits']);

        return [
            'entry' => self::describeStep($steps[0]),
            ...self::stepDetails($analytics, $steps[0], 'entry_'),
            'exit' => self::describeStep($steps[1]),
            ...self::stepDetails($analytics, $steps[1], 'exit_'),
            'entered' => $journey['entered'],
            'completed' => $journey['completed'],
            'completion_rate' => $journey['entered'] > 0 ? round($journey['completed'] / $journey['entered'] * 100, 1) : 0,
            'top_paths' => array_slice($paths, 0, 10),
        ];
    }

    /** The bot report without its hourly series and raw user agents. */
    private static function blockedTraffic(array $bots, int $limit): array
    {
        return [
            'total' => $bots['total'],
            'internal_traffic' => $bots['internal'],
            'left_without_interacting' => $bots['left'],
            'categories' => array_values(array_filter(
                array_map(static fn(array $category): array => ['category' => $category['category'], 'requests' => $category['count']], $bots['categories']),
                static fn(array $category): bool => $category['requests'] > 0,
            )),
            'robots' => array_slice(array_map(static fn(array $bot): array => [
                'name' => $bot['name'],
                'operator' => $bot['operator'] ?? '',
                'category' => $bot['category'],
                'requests' => $bot['count'],
            ], $bots['bots']), 0, $limit),
            'reasons' => array_slice($bots['reasons'], 0, $limit),
            'targeted_websites' => array_slice($bots['origins'], 0, $limit),
        ];
    }

    /** @return list<array{type: string, value: string, entry_only?: true}> */
    private static function funnelSteps(mixed $steps): array
    {
        if (!is_array($steps) || $steps === [] || count($steps) > 12) {
            throw new InvalidArgumentException('steps must list between 1 and 12 steps, e.g. [{"page": "/pricing"}, {"event": "Signup"}].');
        }
        $clean = [];
        foreach (array_values($steps) as $i => $step) {
            $page = is_array($step) ? self::text($step, 'page') : null;
            $event = is_array($step) ? self::text($step, 'event') : null;
            if (($page === null) === ($event === null)) {
                throw new InvalidArgumentException('Each step needs either a page or an event, e.g. {"page": "/pricing"} or {"event": "Signup"}.');
            }
            $entryOnly = !empty($step['entry_only']);
            if ($entryOnly && ($i > 0 || $page === null)) {
                throw new InvalidArgumentException('entry_only only applies to the first step, when it is a page.');
            }
            $clean[] = ($page !== null ? ['type' => 'pageview', 'value' => $page] : ['type' => 'event', 'value' => (string) $event])
                + ($entryOnly ? ['entry_only' => true] : []);
        }
        return $clean;
    }

    /**
     * A funnel, goal or journey to create, checked against the saved ones.
     *
     * @param list<array{id: int, name: string, kind: string, steps: list<array<string, mixed>>}> $saved
     * @return array{name: string, kind: string, steps: list<array{type: string, value: string, entry_only?: bool}>}
     */
    private static function newFunnel(array $saved, array $args): array
    {
        $kind = isset($args['kind']) ? self::choice($args, 'kind', SavedFunnels::KINDS) : 'funnel';
        return ['name' => self::funnelName($args, $saved), 'kind' => $kind, 'steps' => self::kindSteps($kind, $args['steps'] ?? null)];
    }

    /**
     * A saved funnel, goal or journey with its new name or steps. Its kind stays the same.
     *
     * @param list<array{id: int, name: string, kind: string, steps: list<array<string, mixed>>}> $saved
     * @return array{id: int, name: string, kind: string, steps: list<array<string, mixed>>}
     */
    private static function editedFunnel(array $saved, array $args): array
    {
        $id = is_numeric($args['id'] ?? null) ? (int) $args['id'] : 0;
        $current = array_values(array_filter($saved, static fn(array $funnel): bool => $funnel['id'] === $id))[0]
            ?? throw new InvalidArgumentException('No funnel, goal or journey has the id ' . $id . ': use an id from get_funnel.');
        if (!isset($args['name']) && !isset($args['steps'])) {
            throw new InvalidArgumentException('Pass a new name, new steps, or both.');
        }
        $others = array_filter($saved, static fn(array $funnel): bool => $funnel['id'] !== $id);
        return [
            'id' => $id,
            'name' => isset($args['name']) ? self::funnelName($args, $others) : $current['name'],
            'kind' => $current['kind'],
            'steps' => isset($args['steps']) ? self::kindSteps($current['kind'], $args['steps']) : $current['steps'],
        ];
    }

    /**
     * Steps for a funnel of this kind: a goal has exactly one, a journey two.
     *
     * @return list<array{type: string, value: string, entry_only?: bool}>
     */
    private static function kindSteps(string $kind, mixed $steps): array
    {
        $steps = self::funnelSteps($steps);
        if ($kind === 'goal' && count($steps) !== 1) {
            throw new InvalidArgumentException('A goal has exactly one step: the page or event that marks success.');
        }
        if ($kind === 'journey' && count($steps) !== 2) {
            throw new InvalidArgumentException('A journey has exactly two steps: its entry, then its exit.');
        }
        return $steps;
    }

    /**
     * A new name, unused by the other saved funnels: the read tools find funnels by name.
     *
     * @param array<array{id: int, name: string}> $others
     */
    private static function funnelName(array $args, array $others): string
    {
        $name = self::text($args, 'name') ?? throw new InvalidArgumentException('name must not be empty.');
        if (mb_strlen($name) > 80) {
            throw new InvalidArgumentException('name is limited to 80 characters.');
        }
        foreach ($others as $funnel) {
            if (strcasecmp($funnel['name'], $name) === 0) {
                throw new InvalidArgumentException('A funnel, goal or journey is already named "' . $funnel['name'] . '" (id ' . $funnel['id'] . '): choose another name, or edit it with update_funnel.');
            }
        }
        return $name;
    }

    private static function describeStep(array $step): string
    {
        return match ($step['type'] ?? '') {
            'pageview' => 'Page ',
            // Stands for the middle of a long path, see FunnelsReport::journey().
            'more' => '',
            default => 'Event ',
        } . ($step['value'] ?? '');
    }

    /** A step in a list of saved funnels, where nothing else tells its options. */
    private static function describeSavedStep(array $step): string
    {
        return self::describeStep($step) . (empty($step['entry_only']) ? '' : ' (visit starts here)');
    }

    /**
     * What a step stands for: the number of pages of a pattern, and whether the visit starts on it.
     *
     * @param array{type: string, value: string, entry_only?: bool} $step
     * @return array<string, int|true>
     */
    private static function stepDetails(SiteAnalytics $analytics, array $step, string $prefix = ''): array
    {
        $details = [];
        if ($step['type'] === 'pageview' && PagePattern::isPattern($step['value'])) {
            $details[$prefix . 'matched_pages'] = count($analytics->pagesMatching($step['value']));
        }
        if (!empty($step['entry_only'])) {
            $details['entry_only'] = true;
        }
        return $details;
    }

    /** @param list<string> $allowed */
    private static function choice(array $args, string $key, array $allowed): string
    {
        $value = $args[$key] ?? null;
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            throw new InvalidArgumentException("{$key} must be one of: " . implode(', ', $allowed) . '.');
        }
        return $value;
    }
}
