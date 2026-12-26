<?php

namespace App\Contacts;

use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

final class XlsxContactReader extends ContactFileReader
{
    /** Sheets that only hold documentation shipped with a template. */
    public const HELP_SHEETS = ['guide', 'petunjuk', 'panduan', 'panduan variabel', 'instruksi'];

    private ?string $sheetName = null;

    public function sheets(): array
    {
        $reader = new XlsxReader($this->options());
        $reader->open($this->path);

        try {
            $names = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                $names[] = $sheet->getName();
            }

            return $names;
        } finally {
            $reader->close();
        }
    }

    public function useSheet(string $name): void
    {
        $this->sheetName = $name;
        $this->headerIndex = null;
    }

    protected function rawRows(): \Generator
    {
        $reader = new XlsxReader($this->options());
        $reader->open($this->path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                if (! $this->isSelected($sheet->getName())) {
                    continue;
                }

                foreach ($sheet->getRowIterator() as $row) {
                    $cells = array_map(static fn ($cell) => $cell->getValue(), $row->getCells());
                    yield self::normalizeRow($cells);
                }

                return; // one sheet per import
            }
        } finally {
            $reader->close();
        }
    }

    private function isSelected(string $name): bool
    {
        if ($this->sheetName !== null) {
            return strcasecmp($name, $this->sheetName) === 0;
        }

        return ! in_array(strtolower(trim($name)), self::HELP_SHEETS, true);
    }

    private function options(): XlsxOptions
    {
        $options = new XlsxOptions;
        // Date cells stay DateTime objects so cellText() formats them consistently.
        $options->SHOULD_FORMAT_DATES = false;

        return $options;
    }
}
