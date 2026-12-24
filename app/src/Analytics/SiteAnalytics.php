<?php

declare(strict_types=1);

namespace Petitstats\Analytics;

use Petitstats\Analytics\Reports\AcquisitionReport;
use Petitstats\Analytics\Reports\AiTrafficReport;
use Petitstats\Analytics\Reports\BotsReport;
use Petitstats\Analytics\Reports\CountriesReport;
use Petitstats\Analytics\Reports\EnvironmentReport;
use Petitstats\Analytics\Reports\EventsReport;
use Petitstats\Analytics\Reports\FunnelsReport;
use Petitstats\Analytics\Reports\PagesReport;
use Petitstats\Analytics\Reports\ReferrersReport;
use Petitstats\Analytics\Reports\RevenueReport;
use Petitstats\Analytics\Reports\SessionsReport;
use Petitstats\Analytics\Reports\SummaryReport;
use Petitstats\Analytics\Reports\TimeseriesReport;
use Petitstats\Database\Connections;
use Petitstats\Database\DatabaseConnection;
use Petitstats\Sites\SiteRegistry;

/**
 * Analytics reports for one website over one period, with the dashboard
 * filters applied. Every analytics endpoint reads its numbers from here
 * instead of querying the database itself; each report lives in its own
 * class under Reports/.
 */
final class SiteAnalytics
{
    public const ENVIRONMENT_FIELDS = EnvironmentReport::FIELDS;

    public readonly string $siteId;
    public readonly Period $period;
    /** @var array<string, string[]> */
    public readonly array $filters;

    private readonly ReportQuery $query;
    private readonly SummaryReport $summary;
    /** @var list<string>|null */
    private ?array $recordedPages = null;

    /** @param array<string, string[]> $filters see AnalyticsFilters::fromRequest() */
    public function __construct(DatabaseConnection $db, string $siteId, Period $period, array $filters = [])
    {
        $this->siteId = $siteId;
        $this->period = $period;
        $this->filters = $filters;
        $this->query = new ReportQuery($db, $siteId, $period, $filters);
        $this->summary = new SummaryReport($this->query);
    }

    /** @param array<string, string[]> $filters */
    public static function open(?string $siteId, Period $period, array $filters = []): self
    {
        $siteId = SiteRegistry::requireId($siteId);
        return new self(Connections::forSite($siteId), $siteId, $period, $filters);
    }

    /** Distinct visitors active in the last 5 minutes. */
    public function liveVisitors(): int
    {
        return $this->summary->liveVisitors();
    }

    /** @see SummaryReport::get() */
    public function summary(): array
    {
        return $this->summary->get();
    }

    /** @see TimeseriesReport::get() */
    public function timeseries(): array
    {
        return (new TimeseriesReport($this->query))->get();
    }

    /** Traffic per day of the period, even for a custom period of a day or two. @see TimeseriesReport::get() */
    public function dailyTimeseries(): array
    {
        return (new TimeseriesReport($this->query, daily: true))->get();
    }

    /** Time of the website's first recorded action (UTC, "Y-m-d H:i:s"), or null when it has none yet. */
    public function firstActivity(): ?string
    {
        $first = $this->query->db->querySingle('SELECT MIN(timestamp) FROM user_activity');
        return $first === null || $first === false ? null : (string) $first;
    }

    /** @see PagesReport::top() */
    public function topPages(int $limit = 100, ?string $search = null): array
    {
        return (new PagesReport($this->query, $this->summary))->top($limit, $search);
    }

    /**
     * @see PagesReport::recorded()
     * @return list<string>
     */
    public function recordedPages(): array
    {
        return $this->recordedPages ??= (new PagesReport($this->query, $this->summary))->recorded();
    }

    /**
     * The pages ever recorded that a page of a funnel or filter stands for.
     *
     * @see PagePattern
     * @return list<string>
     */
    public function pagesMatching(string $pattern): array
    {
        return PagePattern::filter($pattern, $this->recordedPages());
    }

    /** @see ReferrersReport::top() */
    public function topReferrers(int $limit = 100): array
    {
        return (new ReferrersReport($this->query))->top($limit);
    }

    /** @see EventsReport::top() */
    public function topEvents(int $limit = 100, ?string $search = null): array
    {
        return (new EventsReport($this->query))->top($limit, $search);
    }

    /** @see EventsReport::details() */
    public function eventDetails(string $event, ?string $property = null, int $limit = 10): array
    {
        return (new EventsReport($this->query))->details($event, $property, $limit);
    }

    /**
     * @see FunnelsReport::progress()
     * @param list<array{type: string, value: string, entry_only?: bool}> $steps
     * @return list<int>
     */
    public function funnelProgress(array $steps): array
    {
        return (new FunnelsReport($this->query))->progress($steps);
    }

    /**
     * @see FunnelsReport::progressOfAll()
     * @param list<list<array{type: string, value: string, entry_only?: bool}>> $funnels
     * @return list<list<int>>
     */
    public function funnelsProgress(array $funnels): array
    {
        return (new FunnelsReport($this->query))->progressOfAll($funnels);
    }

    /**
     * @see FunnelsReport::journey()
     *
     * @param list<array{type: string, value: string, entry_only?: bool}> $steps
     */
    public function journey(array $steps, bool $allTime = false): array
    {
        return (new FunnelsReport($this->query))->journey($steps, $allTime);
    }

    /**
     * @see FunnelsReport::saved()
     * @return list<array{id: int, name: string, kind: string, steps: list<array{type: string, value: string, label?: string, entry_only?: bool}>}>
     */
    public function savedFunnels(): array
    {
        return (new FunnelsReport($this->query))->saved();
    }

    /** @see EnvironmentReport::get() */
    public function environment(string $field, int $limit = 50): array
    {
        return (new EnvironmentReport($this->query, $this->summary))->get($field, $limit);
    }

    /** @see CountriesReport::get() */
    public function countries(int $limit = 100): array
    {
        return (new CountriesReport($this->query, $this->summary))->get($limit);
    }

    /**
     * @see AcquisitionReport::get()
     * @return array<string, list<array{name: string, sessions: int}>>
     */
    public function acquisition(): array
    {
        return (new AcquisitionReport($this->query, new RevenueReport($this->query, $this->summary)))->get();
    }

    /** The currency the revenue of the period is counted in, null without any order. */
    public function revenueCurrency(): ?string
    {
        return (new RevenueReport($this->query, $this->summary))->bySession($this->period->startText())['currency'];
    }

    /** @see RevenueReport::get() */
    public function revenue(): array
    {
        return (new RevenueReport($this->query, $this->summary))->get();
    }

    /**
     * @param 'day'|'week'|null $interval
     * @see RevenueReport::details()
     */
    public function revenueDetails(?string $interval = null, int $limit = 100): array
    {
        return (new RevenueReport($this->query, $this->summary))->details($interval, $limit);
    }

    /** @see RevenueReport::payments() */
    public function payments(int $limit, int $offset = 0): array
    {
        return (new RevenueReport($this->query, $this->summary))->payments($limit, $offset);
    }

    /**
     * Revenue beside the traffic, null without any order in the period.
     *
     * @param list<array{timestamp: int|float}> $slots the slots of timeseries()
     * @see RevenueReport::overview()
     */
    public function revenueOverview(array $slots): ?array
    {
        return (new RevenueReport($this->query, $this->summary))->overview($slots);
    }

    /** @see AiTrafficReport::get() */
    public function aiTraffic(string $agent = '', string $page = ''): array
    {
        return (new AiTrafficReport($this->query, $agent, $page))->get();
    }

    /** @see SessionsReport::latest() */
    public function latestVisits(int $limit = 10): array
    {
        return (new SessionsReport($this->query))->latest($limit);
    }

    /** @see SessionsReport::visit() */
    public function visit(string $visitId): ?array
    {
        return (new SessionsReport($this->query))->visit($visitId);
    }

    /** @see BotsReport::summary() */
    public function botActivity(): array
    {
        return (new BotsReport($this->query))->summary();
    }
}
