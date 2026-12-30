<?php

namespace App\Support\Legacy;

use Closure;
use Throwable;

/**
 * What legacy:import did, or would do in a dry run: one entry per advisor
 * and per project, named with its name and its id on the previous website,
 * with notes for whoever reviews it. Never phone numbers, emails or
 * network addresses (Ley 1581): the notes say what was wrong, not the data.
 */
final class LegacyImportReport
{
    /** @var array<string, array{title: string, notes: list<string>, printed: int}> */
    private array $entries = [];

    /** @var array<string, list<string>> section => entry keys, in order */
    private array $sections = [];

    /** @var list<string> */
    private array $general = [];

    private int $failures = 0;

    /**
     * @param  (Closure(string, list<string>): void)|null  $printer  gets the section and the lines of each entry as soon as it is finished
     */
    public function __construct(private readonly ?Closure $printer = null) {}

    public function note(string $section, int|string $legacyId, string $name, string $note): void
    {
        $key = $section.':'.$legacyId;

        if (! isset($this->entries[$key])) {
            $this->entries[$key] = ['title' => __(':name (no. :id)', ['name' => $name, 'id' => $legacyId]), 'notes' => [], 'printed' => 0];
            $this->sections[$section][] = $key;
        }

        $this->entries[$key]['notes'][] = $note;
    }

    /**
     * An error for the report: its kind and code only. The message of a
     * database error carries the SQL with its values (an advisor's phone
     * or email, for example), so it never goes into the report.
     */
    public static function describe(Throwable $exception): string
    {
        $code = $exception->getCode();

        return class_basename($exception).($code !== 0 && $code !== '' ? ' '.$code : '');
    }

    /**
     * A note about something that was not imported because of an error: the
     * command then fails, and running it again tries once more.
     */
    public function failure(string $section, int|string $legacyId, string $name, string $note): void
    {
        $this->note($section, $legacyId, $name, $note);
        $this->failures++;
    }

    public function failures(): int
    {
        return $this->failures;
    }

    /**
     * An entry is done: it is printed at once, so a run that is cut short
     * leaves in its log what it did.
     */
    public function finish(string $section, int|string $legacyId, int $position, int $total): void
    {
        $key = $section.':'.$legacyId;

        if ($this->printer === null || ! isset($this->entries[$key])) {
            return;
        }

        ($this->printer)($section, $this->entryLines($key, "[{$position}/{$total}] "));
    }

    public function general(string $note): void
    {
        $this->general[] = $note;
    }

    /**
     * @return list<string> the notes of one entry
     */
    public function notesFor(string $section, int|string $legacyId): array
    {
        return $this->entries[$section.':'.$legacyId]['notes'] ?? [];
    }

    /**
     * The report as lines of text, section by section: what was not
     * printed yet.
     *
     * @param  array<string, string>  $headings  section => heading, in the order to print
     * @return list<string>
     */
    public function lines(array $headings): array
    {
        $lines = [];

        foreach ($headings as $section => $heading) {
            $pending = array_filter($this->sections[$section] ?? [], fn (string $key): bool => $this->entries[$key]['printed'] < count($this->entries[$key]['notes']));

            if ($pending === []) {
                continue;
            }

            $lines[] = '';
            $lines[] = $heading;

            foreach ($pending as $key) {
                array_push($lines, ...$this->entryLines($key));
            }
        }

        foreach ($this->general as $note) {
            $lines[] = $note;
        }

        return $lines;
    }

    /**
     * The title of an entry and its notes not printed yet, now printed.
     *
     * @return list<string>
     */
    private function entryLines(string $key, string $counter = ''): array
    {
        $entry = $this->entries[$key];
        $lines = ['- '.$counter.$entry['title']];

        foreach (array_slice($entry['notes'], $entry['printed']) as $note) {
            $lines[] = '    · '.$note;
        }

        $this->entries[$key]['printed'] = count($entry['notes']);

        return $lines;
    }
}
