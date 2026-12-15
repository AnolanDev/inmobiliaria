<?php

namespace App\Support\Legacy;

/**
 * Texts of the previous website. Its descriptions may carry HTML (from a
 * visual editor): SafeMarkdown would drop the tags and run the paragraphs
 * together, so they become plain text first, one line per paragraph or
 * line break, with their entities decoded and their emojis kept. Links
 * stay as their text.
 */
final class LegacyText
{
    /** Tags that end a line: paragraphs, line breaks, headings, list items… */
    private const LINE_ENDS = '#<br\s*/?>|</(p|div|h[1-6]|li|ul|ol|blockquote|tr|section|article)>#i';

    /**
     * @return array{text: string|null, converted: bool} null when nothing is left
     */
    public static function plain(?string $value): array
    {
        $value = $value ?? '';
        $converted = preg_match('~<[a-z!/][^>]*>|&[a-z0-9#]+;~i', $value) === 1;

        if ($converted) {
            $value = (string) preg_replace(self::LINE_ENDS, "\n", $value);
            $value = (string) preg_replace('#<li[^>]*>#i', '- ', $value);
            $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $value = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $value);
        $lines = array_map(fn (string $line): string => trim((string) preg_replace('/[ \t]+/', ' ', $line)), explode("\n", $value));
        $text = trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));

        return ['text' => $text === '' ? null : $text, 'converted' => $converted];
    }

    /**
     * Signs of UTF-8 read as Latin-1 ("TurÃ­stico", "Â ", "â€œ"): worth a
     * look before the real import.
     */
    public static function looksDamaged(?string $value): bool
    {
        return $value !== null && preg_match('/Ã[\x{0080}-\x{00BF}]|Â[\x{0080}-\x{00BF}]|â€/u', $value) === 1;
    }
}
