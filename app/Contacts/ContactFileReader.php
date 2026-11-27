<?php

namespace App\Contacts;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * One row-reading contract for CSV and XLSX, so the importer never has to care
 * which format the user uploaded.
 *
 * Templates ship with a banner row above the header, so the header is the
 * first row that actually looks tabular (two or more filled cells) rather than
 * blindly the first line.
 */
abstract class ContactFileReader
{
    /** Highest number of data rows a single import accepts. */
    public const MAX_ROWS = 50000;

    /** Highest number of columns read from a file; the rest is ignored. */
    public const MAX_COLUMNS = 30;

    protected ?int $headerIndex = null;

    public function __construct(protected string $path) {}

    public static function make(string $path, string $format): self
    {
        return match (strtolower($format)) {
            'xlsx' => new XlsxContactReader($path),
            'csv' => new CsvContactReader($path),
            default => throw new InvalidArgumentException("Unsupported import format: {$format}"),
        };
    }

    /** @return list<string> sheet names; empty when the format has no sheets */
    abstract public function sheets(): array;

    abstract public function useSheet(string $name): void;

    /** @return \Generator<int, list<string>> every row, converted to strings */
    abstract protected function rawRows(): \Generator;

    /** @return list<string> the header row, trimmed and without a BOM */
    final public function headers(): array
    {
        $target = $this->headerIndex();

        foreach ($this->rawRows() as $index => $row) {
            if ($index !== $target) {
                continue;
            }
            $row[0] = self::stripBom($row[0] ?? '');

            return $row;
        }

        return [];
    }

    /** @return \Generator<int, list<string>> data rows, header (and any banner) already skipped */
    final public function rows(): \Generator
    {
        $target = $this->headerIndex();
        $yielded = 0;

        foreach ($this->rawRows() as $index => $row) {
            if ($index <= $target || self::isBlankRow($row)) {
                continue;
            }
            if (++$yielded > self::MAX_ROWS) {
                return;
            }

            yield $row;
        }
    }

    /** Row number (0-based) that holds the column names. */
    final public function headerIndex(): int
    {
        if ($this->headerIndex !== null) {
            return $this->headerIndex;
        }

        $firstFilled = -1;

        foreach ($this->rawRows() as $index => $row) {
            if (self::isBlankRow($row)) {
                continue;
            }
            if ($firstFilled < 0) {
                $firstFilled = $index;
            }
            if (self::filledCells($row) >= 2) {
                return $this->headerIndex = $index;
            }
        }

        return $this->headerIndex = max(0, $firstFilled);
    }

    /** Header cells become lowercase keys: "Company Name *" -> "company_name". */
    public static function headerKey(string $header): string
    {
        $key = strtolower(trim($header));
        $key = str_replace(['*', '(', ')', '/', '\\'], '', $key);
        $key = preg_replace('/[^a-z0-9_]+/', '_', $key) ?? $key;

        return trim($key, '_') ?: 'column';
    }

    /** Every cell as a string; dates as Y-m-d, integral floats without scientific notation. */
    protected static function cellText(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_string($value) => str_replace("\u{00A0}", ' ', trim($value)),
            is_bool($value) => $value ? '1' : '',
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) => fmod($value, 1.0) === 0.0 ? sprintf('%.0f', $value) : (string) $value,
            is_int($value) => (string) $value,
            default => trim((string) $value),
        };
    }

    /** @param  list<mixed>  $cells */
    protected static function isBlankRow(array $cells): bool
    {
        return self::filledCells($cells) === 0;
    }

    /** @param  list<mixed>  $cells */
    protected static function filledCells(array $cells): int
    {
        $filled = 0;
        foreach ($cells as $cell) {
            if (self::cellText($cell) !== '') {
                $filled++;
            }
        }

        return $filled;
    }

    /** @param  list<mixed>  $cells */
    protected static function normalizeRow(array $cells): array
    {
        $out = [];
        foreach (array_slice($cells, 0, self::MAX_COLUMNS) as $cell) {
            $out[] = self::cellText($cell);
        }

        return $out;
    }

    protected static function stripBom(string $value): string
    {
        return str_starts_with($value, "\u{FEFF}") ? substr($value, 3) : $value;
    }
}
