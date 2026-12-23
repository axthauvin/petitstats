<?php

declare(strict_types=1);

namespace Petitstats\Analytics\Reports;

use Generator;
use Petitstats\Analytics\PagePattern;
use Petitstats\Analytics\ReportQuery;
use Throwable;

/** Funnels, goals and journeys: the saved ones and how far visits went through them. */
final class FunnelsReport
{
    /** Steps drawn for one path of a journey, its exit included. */
    private const MAX_PATH = 12;

    public function __construct(private readonly ReportQuery $query) {}

    /**
     * How many visits reached each step of a funnel, in order. A step is a page
     * (`pageview`, which may be a PagePattern) or a custom event; a visit counts
     * once for a step, after it went through every previous step.
     *
     * @param list<array{type: string, value: string, entry_only?: bool}> $steps
     * @return list<int>
     */
    public function progress(array $steps): array
    {
        return $this->progressOfAll([$steps])[0];
    }

    /**
     * progress() of several funnels, reading the visits once.
     *
     * @param list<list<array{type: string, value: string, entry_only?: bool}>> $funnels
     * @return list<list<int>>
     */
    public function progressOfAll(array $funnels): array
    {
        $progress = array_map(static fn(array $steps): array => array_fill(0, count($steps), 0), $funnels);
        if ($funnels === []) {
            return [];
        }
        $needsEntry = array_filter($funnels, self::isEntryOnly(...)) !== [];
        foreach ($this->visits($needsEntry) as [$actions, $entry]) {
            foreach ($funnels as $i => $steps) {
                foreach (array_keys(self::reached($steps, $actions, $entry)) as $step) {
                    $progress[$i][$step]++;
                }
            }
        }
        return $progress;
    }

    /**
     * The paths visits took from an entry step to an exit step: how many visits
     * entered, how many reached the exit, and the most common steps in between
     * as a tree (the 3 most common next steps at each level). Every visit that
     * reached the exit counts, however long it took: only the path drawn in the
     * tree is shortened to MAX_PATH steps.
     *
     * @param list<array{type: string, value: string, entry_only?: bool}> $steps the entry and the exit
     * @param bool $allTime over all the data instead of the period
     * @return array{entered: int, completed: int, tree: array<string, mixed>}
     */
    public function journey(array $steps, bool $allTime = false): array
    {
        $tree = ['count' => 0, 'children' => []];
        if (count($steps) < 2) {
            return ['entered' => 0, 'completed' => 0, 'tree' => $tree];
        }
        $steps = array_slice($steps, 0, 2);
        $entered = 0;
        $completed = 0;
        foreach ($this->visits(self::isEntryOnly($steps), $allTime) as [$actions, $entry]) {
            $reached = self::reached($steps, $actions, $entry);
            if ($reached === []) {
                continue;
            }
            $entered++;
            if (count($reached) === 2) {
                $completed++;
                self::addPath($tree, self::path(array_slice($actions, $reached[0] + 1, $reached[1] - $reached[0])));
            }
        }
        $trim = static function (array $node) use (&$trim): array {
            $children = array_values($node['children'] ?? []);
            usort($children, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);
            $node['children'] = array_map($trim, array_slice($children, 0, 3));
            return $node;
        };
        return ['entered' => $entered, 'completed' => $completed, 'tree' => $trim($tree)];
    }

    /**
     * Every visit with its actions in order, and the position of the page it
     * started on: null when it saw no page, or started before the period.
     *
     * @param bool $needsEntry whether visits started before the period have to be told apart
     * @return Generator<int, array{list<array{name: string, path: string}>, ?int}>
     */
    private function visits(bool $needsEntry, bool $allTime = false): Generator
    {
        $start = $allTime ? '1970-01-01 00:00:00' : $this->query->period->startText();
        $end = $allTime ? '9999-12-31 23:59:59' : $this->query->period->endText();
        $startedBefore = $needsEntry && !$allTime ? $this->visitsStartedBefore() : [];

        $stmt = $this->query->db->prepare("SELECT session_id, json_extract(action, '$.name') AS name, json_extract(action, '$.data.path') AS path FROM user_activity WHERE timestamp >= :start AND timestamp <= :end" . $this->query->condition() . ' ORDER BY session_id, timestamp, id');
        $stmt->bindValue(':start', $start, SQLITE3_TEXT);
        $stmt->bindValue(':end', $end, SQLITE3_TEXT);
        $rows = $stmt->execute();
        $session = null;
        $actions = [];
        $entry = null;
        while ($rows && ($row = $rows->fetchArray(SQLITE3_ASSOC))) {
            if ($session !== (string) $row['session_id']) {
                if ($session !== null) {
                    yield [$actions, isset($startedBefore[$session]) ? null : $entry];
                }
                $session = (string) $row['session_id'];
                $actions = [];
                $entry = null;
            }
            $name = (string) $row['name'];
            if ($name === 'pageview') {
                $entry ??= count($actions);
            }
            // A page recorded without a path is the home page, as in the other reports.
            $actions[] = ['name' => $name, 'path' => (string) $row['path'] ?: '/'];
        }
        if ($session !== null) {
            yield [$actions, isset($startedBefore[$session]) ? null : $entry];
        }
    }

    /**
     * The visits under way when the period starts, which entered before it. A
     * visit ends after 30 minutes without activity, so they are all seen again
     * early in the period: its first day is more than enough.
     *
     * @return array<string, true>
     */
    private function visitsStartedBefore(): array
    {
        $start = $this->query->period->startText();
        $firstDay = gmdate('Y-m-d H:i:s', $this->query->period->start + 86400);
        $visits = [];
        foreach ($this->query->rows(
            "SELECT DISTINCT session_id FROM user_activity
             WHERE session_id IN (SELECT session_id FROM user_activity WHERE timestamp >= :start AND timestamp <= :first_day)
               AND timestamp < :start AND json_extract(action, '$.name') = 'pageview'",
            [':start' => $start, ':first_day' => $firstDay],
        ) as $row) {
            $visits[(string) $row['session_id']] = true;
        }
        return $visits;
    }

    /**
     * The position of the action that validated each step a visit reached. One
     * action never validates two steps.
     *
     * @param list<array{type: string, value: string, entry_only?: bool}> $steps
     * @param list<array{name: string, path: string}> $actions
     * @return list<int>
     */
    private static function reached(array $steps, array $actions, ?int $entry): array
    {
        $from = 0;
        if (self::isEntryOnly($steps)) {
            if ($entry === null || !self::matches($steps[0], $actions[$entry])) {
                return [];
            }
            $from = $entry;
        }
        $reached = [];
        for ($i = $from, $count = count($actions); $i < $count && isset($steps[count($reached)]); $i++) {
            if (self::matches($steps[count($reached)], $actions[$i])) {
                $reached[] = $i;
            }
        }
        return $reached;
    }

    /** @param list<array{type: string, value: string, entry_only?: bool}> $steps */
    private static function isEntryOnly(array $steps): bool
    {
        return ($steps[0]['type'] ?? '') === 'pageview' && !empty($steps[0]['entry_only']);
    }

    /**
     * @param array{type: string, value: string} $step
     * @param array{name: string, path: string} $action
     */
    private static function matches(array $step, array $action): bool
    {
        return $step['type'] === 'pageview'
            ? $action['name'] === 'pageview' && PagePattern::matches($step['value'], $action['path'])
            : $action['name'] === $step['value'];
    }

    /**
     * The steps of a completed path, down to its exit. A path longer than
     * MAX_PATH keeps its first steps and its exit, around a "more" step.
     *
     * @param list<array{name: string, path: string}> $actions
     * @return list<array{type: string, value: string}>
     */
    private static function path(array $actions): array
    {
        $exit = array_pop($actions);
        $path = [];
        foreach ($actions as $action) {
            // Internal signals such as _ml_engaged are not steps the visitor took.
            if ($action['name'] !== '' && !str_starts_with($action['name'], '_ml_')) {
                $path[] = self::pathStep($action);
            }
        }
        if (count($path) >= self::MAX_PATH) {
            $hidden = count($path) - (self::MAX_PATH - 2);
            $path = [...array_slice($path, 0, self::MAX_PATH - 2), ['type' => 'more', 'value' => $hidden . ' more steps']];
        }
        return $exit === null ? $path : [...$path, self::pathStep($exit)];
    }

    /**
     * @param array{name: string, path: string} $action
     * @return array{type: string, value: string}
     */
    private static function pathStep(array $action): array
    {
        return $action['name'] === 'pageview' ? ['type' => 'pageview', 'value' => $action['path']] : ['type' => 'event', 'value' => $action['name']];
    }

    /**
     * Adds one completed journey to the tree, counting each step along its branch.
     *
     * @param array{count: int, children: array<string, mixed>} $tree
     * @param list<array{type: string, value: string}> $path
     */
    private static function addPath(array &$tree, array $path): void
    {
        $node = &$tree;
        $node['count']++;
        foreach ($path as $step) {
            $key = $step['type'] . '|' . $step['value'];
            $node['children'][$key] ??= $step + ['count' => 0, 'children' => []];
            $node = &$node['children'][$key];
            $node['count']++;
        }
        unset($node);
    }

    /**
     * Funnels, goals and journeys saved in the dashboard.
     *
     * @return list<array{id: int, name: string, kind: string, steps: list<array{type: string, value: string, label?: string, entry_only?: bool}>}>
     */
    public function saved(): array
    {
        // The table only exists once someone opened the funnels page: SQLite then
        // warns and returns false, PDO (MySQL) throws.
        try {
            $result = @$this->query->db->query('SELECT id, name, kind, steps FROM funnels ORDER BY created_at DESC, id DESC');
        } catch (Throwable) {
            return [];
        }
        $funnels = [];
        while ($result && ($row = $result->fetchArray(SQLITE3_ASSOC))) {
            $funnels[] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'kind' => (string) ($row['kind'] ?: 'funnel'), 'steps' => json_decode((string) $row['steps'], true) ?: []];
        }
        return $funnels;
    }
}
