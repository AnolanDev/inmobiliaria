<?php

namespace App\Support;

/**
 * Reads a units CSV as Excel in Spanish writes it, or as other tools do:
 *
 * - UTF-8 with or without BOM; a file that is not valid UTF-8 is read as
 *   Windows-1252 (Excel's "CSV (delimitado por comas)" on Windows);
 * - ";" or "," as the separator, whichever appears more in the header row;
 *   quoted cells may hold the other one and line breaks;
 * - rows whose first cell starts with "#" are comments, empty rows are
 *   skipped.
 *
 * Row numbers count every row of the file, as a spreadsheet shows them.
 */
final class UnitCsvReader
{
    public const MAX_ROWS = 1000;

    public const MAX_BYTES = 1024 * 1024;

    public const REQUIRED_COLUMNS = ['code', 'type', 'area_m2'];

    public const OPTIONAL_COLUMNS = ['price_per_m2', 'status', 'description'];

    /**
     * @return array{rows: list<array{line: int, cells: array<string, string>}>, error: string|null}
     */
    public function read(string $path): array
    {
        $size = @filesize($path);

        if ($size === false || $size > self::MAX_BYTES) {
            return self::failure(__('The file must weigh at most 1 MB.'));
        }

        $content = (string) file_get_contents($path);

        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        } elseif (! mb_check_encoding($content, 'UTF-8')) {
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return self::failure(__('The file could not be read.'));
        }

        fwrite($stream, $content);
        rewind($stream);

        try {
            return $this->parse($stream, self::separator($content));
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  resource  $stream
     * @return array{rows: list<array{line: int, cells: array<string, string>}>, error: string|null}
     */
    private function parse($stream, string $separator): array
    {
        $header = null;
        $rows = [];
        $line = 0;

        while (($cells = fgetcsv($stream, null, $separator, '"', '')) !== false) {
            $line++;
            $cells = array_map(fn (?string $cell): string => trim((string) $cell), $cells);

            if (implode('', $cells) === '' || str_starts_with($cells[0], '#')) {
                continue;
            }

            if ($header === null) {
                $header = array_map(fn (string $name): string => strtolower($name), $cells);
                $error = self::checkHeader($header);

                if ($error !== null) {
                    return self::failure($error);
                }

                continue;
            }

            if (count($rows) === self::MAX_ROWS) {
                return self::failure(__('The file has more than :max units. Split it into several files.', ['max' => number_format(self::MAX_ROWS, 0, ',', '.')]));
            }

            $values = [];

            foreach ($header as $index => $column) {
                $values[$column] = $cells[$index] ?? '';
            }

            $rows[] = ['line' => $line, 'cells' => $values];
        }

        if ($header === null) {
            return self::failure(__('The file is empty.'));
        }

        if ($rows === []) {
            return self::failure(__('The file has no units, only the header.'));
        }

        return ['rows' => $rows, 'error' => null];
    }

    /**
     * @param  list<string>  $header
     */
    private static function checkHeader(array $header): ?string
    {
        $missing = array_diff(self::REQUIRED_COLUMNS, $header);

        if ($missing !== []) {
            return __('The first row must name the columns. Missing: :columns.', ['columns' => implode(', ', $missing)]);
        }

        $unknown = array_diff($header, [...self::REQUIRED_COLUMNS, ...self::OPTIONAL_COLUMNS]);

        if ($unknown !== []) {
            return __('Unknown columns: :columns. Use the template.', ['columns' => implode(', ', $unknown)]);
        }

        if (count($header) !== count(array_unique($header))) {
            return __('A column appears twice in the first row.');
        }

        return null;
    }

    /**
     * The separator of the first row that is not a comment.
     */
    private static function separator(string $content): string
    {
        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            if (trim($line) !== '' && ! str_starts_with(ltrim($line), '#')) {
                return substr_count($line, ';') >= substr_count($line, ',') ? ';' : ',';
            }
        }

        return ';';
    }

    /**
     * @return array{rows: list<array{line: int, cells: array<string, string>}>, error: string}
     */
    private static function failure(string $error): array
    {
        return ['rows' => [], 'error' => $error];
    }
}
