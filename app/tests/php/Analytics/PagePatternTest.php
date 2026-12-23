<?php

declare(strict_types=1);

namespace Petitstats\Tests\Analytics;

use Petitstats\Analytics\PagePattern;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PagePatternTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> */
    public static function pages(): iterable
    {
        yield 'exact path' => ['/promos', '/promos', true];
        yield 'exact path, longer page' => ['/promos', '/promos/vin', false];
        yield 'exact path, other case' => ['/promos', '/Promos', false];
        yield 'end' => ['/promos/*', '/promos/carrefour', true];
        yield 'end, across slashes' => ['/promos/*', '/promos/carrefour/viande', true];
        yield 'end, without the slash' => ['/promos/*', '/promos', false];
        yield 'end, nothing to replace' => ['/promos/carrefour*', '/promos/carrefour', true];
        yield 'end, other case' => ['/promos/*', '/Promos/carrefour', false];
        yield 'middle' => ['/promos/*/viande', '/promos/auchan/viande', true];
        yield 'middle, other end' => ['/promos/*/viande', '/promos/auchan/vin', false];
        yield 'middle, ends do not overlap' => ['/promos/*/viande', '/promos/viande', false];
        yield 'start' => ['*/viande', '/promos/auchan/viande', true];
        yield 'several' => ['/*/auchan/*', '/promos/auchan/vin', true];
        yield 'several, in order' => ['/*b*a*', '/a-b', false];
        yield 'several, last part found twice' => ['*a*a', '/a', false];
        yield 'side by side' => ['/promos/**', '/promos/vin', true];
        yield 'everything' => ['*', '/', true];
        yield 'percent is literal' => ['/100%/*', '/100x/a', false];
        yield 'percent matches itself' => ['/100%/*', '/100%/a', true];
        yield 'underscore is literal' => ['/a_b*', '/axb', false];
        yield 'underscore matches itself' => ['/a_b*', '/a_b/c', true];
        yield 'regular expression characters are literal' => ['/a.b(c)*', '/axb(c)', false];
        yield 'backslash is literal' => ['/a\\*', '/a\\b', true];
    }

    #[DataProvider('pages')]
    public function testMatches(string $pattern, string $path, bool $matches): void
    {
        $this->assertSame($matches, PagePattern::matches($pattern, $path));
    }
}
