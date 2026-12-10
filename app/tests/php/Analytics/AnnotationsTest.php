<?php

declare(strict_types=1);

namespace Petitstats\Tests\Analytics;

use InvalidArgumentException;
use Petitstats\Analytics\Annotations;
use Petitstats\Database\Connections;
use Petitstats\Database\DatabaseConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnnotationsTest extends TestCase
{
    private DatabaseConnection $db;

    protected function setUp(): void
    {
        $this->db = Connections::forSite('test_site');
        Annotations::ensureTable($this->db);
        $this->db->exec('DELETE FROM annotations');
    }

    public function testNotesComeBackOldestFirstWithTheirUnixTime(): void
    {
        Annotations::save($this->db, null, '2026-11-05 18:00', 'instagram', '', 'Reel');
        Annotations::save($this->db, null, '2026-11-03 09:30:00', 'linkedin', 'https://www.linkedin.com/posts/launch', 'Launch post');

        $notes = Annotations::all($this->db);

        $this->assertSame(['linkedin', 'instagram'], array_column($notes, 'network'));
        $this->assertSame('2026-11-05 18:00:00', $notes[1]['occurred_at']);
        $this->assertSame(gmmktime(9, 30, 0, 11, 3, 2026), $notes[0]['timestamp']);
        $this->assertSame('', $notes[1]['url']);
    }

    public function testEditingANoteReplacesIt(): void
    {
        $id = Annotations::save($this->db, null, '2026-11-03 09:30:00', 'linkedin', '', 'Draft');

        $this->assertSame($id, Annotations::save($this->db, $id, '2026-11-04 10:00:00', 'x', 'x.com/me/status/1', 'Thread'));

        $notes = Annotations::all($this->db);
        $this->assertCount(1, $notes);
        $this->assertSame(['x', 'https://x.com/me/status/1', 'Thread'], [$notes[0]['network'], $notes[0]['url'], $notes[0]['note']]);
    }

    public function testDeletingANoteRemovesIt(): void
    {
        $id = Annotations::save($this->db, null, '2026-11-03 09:30:00', 'linkedin', '', 'Draft');

        Annotations::delete($this->db, $id);

        $this->assertSame([], Annotations::all($this->db));
    }

    public function testAnUnknownNetworkIsKeptAsOther(): void
    {
        Annotations::save($this->db, null, '2026-11-03 09:30:00', 'myspace', '', 'Old times');

        $this->assertSame('other', Annotations::all($this->db)[0]['network']);
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function invalidNotes(): iterable
    {
        yield 'no link and no text' => ['2026-11-03 09:30:00', '', '', 'Add a link or a short note.'];
        yield 'a link that is not a web page' => ['2026-11-03 09:30:00', 'javascript:alert(1)', 'Hi', 'This link does not look right.'];
        yield 'a host without a domain' => ['2026-11-03 09:30:00', 'https://localhost/post', 'Hi', 'This link does not look right.'];
        yield 'a date that does not exist' => ['2026-02-30 09:30:00', '', 'Hi', 'Choose when it happened.'];
        yield 'no date' => ['', '', 'Hi', 'Choose when it happened.'];
        yield 'a text that is too long' => ['2026-11-03 09:30:00', '', str_repeat('a', Annotations::MAX_NOTE + 1), 'Keep the note under 280 characters.'];
    }

    #[DataProvider('invalidNotes')]
    public function testRefusesInvalidNotes(string $when, string $url, string $note, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        Annotations::save($this->db, null, $when, 'linkedin', $url, $note);
    }
}
