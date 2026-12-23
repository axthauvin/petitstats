<?php

declare(strict_types=1);

namespace Petitstats\Analytics;

/**
 * Page paths written with "*", which stands for any characters, "/" included.
 * Every other character is literal, and without "*" only the exact path matches.
 *
 *   /blog/*       every page under /blog/, but not /blog
 *   /blog/guide*  /blog/guide and the pages starting with it
 *   /blog/*-guide the pages under /blog/ ending with -guide
 *
 * Funnels, goals, journeys and page filters all go through matches(). It runs in
 * PHP rather than as a LIKE, which ignores case on SQLite but not on MySQL.
 */
final class PagePattern
{
    public static function isPattern(string $page): bool
    {
        return str_contains($page, '*');
    }

    public static function matches(string $pattern, string $path): bool
    {
        if (!self::isPattern($pattern)) {
            return $path === $pattern;
        }
        $parts = explode('*', $pattern);
        $start = (string) array_shift($parts);
        $end = (string) array_pop($parts);
        $length = strlen($path) - strlen($start) - strlen($end);
        if ($length < 0 || !str_starts_with($path, $start) || !str_ends_with($path, $end)) {
            return false;
        }
        // The parts between two "*" have to follow each other in what remains.
        $middle = substr($path, strlen($start), $length);
        $offset = 0;
        foreach ($parts as $part) {
            $position = strpos($middle, $part, $offset);
            if ($position === false) {
                return false;
            }
            $offset = $position + strlen($part);
        }
        return true;
    }

    /**
     * @param list<string> $paths
     * @return list<string>
     */
    public static function filter(string $pattern, array $paths): array
    {
        return array_values(array_filter($paths, static fn(string $path): bool => self::matches($pattern, $path)));
    }
}
