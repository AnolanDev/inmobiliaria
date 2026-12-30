<?php

namespace App\Support\Legacy;

/**
 * What legacy:verify found. A difference is something the import should
 * never have left (it makes the command fail); a notice is explained by
 * the import's rules or by its report. Projects and advisors go by their
 * number on the previous website, never by name, and without file paths,
 * phone numbers or emails: the output can be pasted in a chat.
 */
final class LegacyVerification
{
    /** @var list<string> */
    private array $differences = [];

    /** @var list<string> */
    private array $notices = [];

    /** @var list<array{label: string, previous: int, current: int}> */
    private array $summary = [];

    public function difference(string $text): void
    {
        $this->differences[] = $text;
    }

    public function notice(string $text): void
    {
        $this->notices[] = $text;
    }

    public function count(string $label, int $previous, int $current): void
    {
        $this->summary[] = ['label' => $label, 'previous' => $previous, 'current' => $current];
    }

    /**
     * @return list<string>
     */
    public function differences(): array
    {
        return $this->differences;
    }

    /**
     * @return list<string>
     */
    public function notices(): array
    {
        return $this->notices;
    }

    /**
     * @return list<array{label: string, previous: int, current: int}>
     */
    public function summary(): array
    {
        return $this->summary;
    }
}
