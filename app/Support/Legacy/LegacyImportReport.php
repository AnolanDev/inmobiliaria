<?php

namespace App\Support\Legacy;

use Throwable;

/**
 * What legacy:import did, or would do in a dry run: one entry per advisor
 * and per project, named with its name and its id on the previous website,
 * with notes for whoever reviews it. Never phone numbers, emails or
 * network addresses (Ley 1581): the notes say what was wrong, not the data.
 */
final class LegacyImportReport
{
    /** @var array<string, array{title: string, notes: list<string>}> */
    private array $entries = [];

    /** @var array<string, list<string>> section => entry keys, in order */
    private array $sections = [];

    /** @var list<string> */
    private array $general = [];

    public function note(string $section, int|string $legacyId, string $name, string $note): void
    {
        $key = $section.':'.$legacyId;

        if (! isset($this->entries[$key])) {
            $this->entries[$key] = ['title' => __(':name (no. :id)', ['name' => $name, 'id' => $legacyId]), 'notes' => []];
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
     * The report as lines of text, section by section.
     *
     * @param  array<string, string>  $headings  section => heading, in the order to print
     * @return list<string>
     */
    public function lines(array $headings): array
    {
        $lines = [];

        foreach ($headings as $section => $heading) {
            if (($this->sections[$section] ?? []) === []) {
                continue;
            }

            $lines[] = '';
            $lines[] = $heading;

            foreach ($this->sections[$section] as $key) {
                $lines[] = '- '.$this->entries[$key]['title'];

                foreach ($this->entries[$key]['notes'] as $note) {
                    $lines[] = '    · '.$note;
                }
            }
        }

        foreach ($this->general as $note) {
            $lines[] = $note;
        }

        return $lines;
    }
}
