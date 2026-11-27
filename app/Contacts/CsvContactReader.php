<?php

namespace App\Contacts;

use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;

final class CsvContactReader extends ContactFileReader
{
    private string $delimiter;

    public function __construct(string $path)
    {
        parent::__construct($path);
        $this->delimiter = $this->detectDelimiter();
    }

    public function sheets(): array
    {
        return [];
    }

    public function useSheet(string $name): void
    {
        // A CSV file has exactly one table; the selection is ignored on purpose.
    }

    protected function rawRows(): \Generator
    {
        $options = new CsvOptions;
        $options->FIELD_DELIMITER = $this->delimiter;

        $reader = new CsvReader($options);
        $reader->open($this->path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $cells = array_map(static fn ($cell) => $cell->getValue(), $row->getCells());
                    yield self::normalizeRow($cells);
                }

                break;
            }
        } finally {
            $reader->close();
        }
    }

    /** OpenSpout v4 does not auto-detect the delimiter, so count the usual suspects on line one. */
    private function detectDelimiter(): string
    {
        $handle = @fopen($this->path, 'rb');
        if ($handle === false) {
            return ',';
        }

        $line = (string) fgets($handle);
        fclose($handle);

        $best = ',';
        $bestCount = 0;
        foreach ([',', ';', "\t", '|'] as $candidate) {
            $count = substr_count($line, $candidate);
            if ($count > $bestCount) {
                $best = $candidate;
                $bestCount = $count;
            }
        }

        return $best;
    }
}
