<?php

namespace Tests\Unit;

use App\Contacts\ContactFileReader;
use App\Contacts\ContactTemplateWriter;
use DateTimeImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\TestCase;

class ContactSpreadsheetTest extends TestCase
{
    /** @var list<string> */
    private array $temporary = [];

    protected function tearDown(): void
    {
        foreach ($this->temporary as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    private function temp(string $extension): string
    {
        $path = sys_get_temp_dir().'/mailroute-test-'.bin2hex(random_bytes(6)).'.'.$extension;
        $this->temporary[] = $path;

        return $path;
    }

    public function test_the_written_template_has_a_banner_header_and_guide_sheet(): void
    {
        $path = $this->temp('xlsx');
        (new ContactTemplateWriter)->writeXlsx($path);

        $reader = ContactFileReader::make($path, 'xlsx');

        $this->assertSame(['Kontak', 'Panduan'], $reader->sheets());
        // The banner sits above the header, so the header is the first tabular row.
        $this->assertSame(1, $reader->headerIndex());
        $this->assertSame(['email *', 'name', 'company', 'phone'], $reader->headers());

        $rows = iterator_to_array($reader->rows());
        $this->assertCount(5, $rows);
        $this->assertSame('raka@contoh.test', $rows[0][0]);
        // Phone numbers must stay text instead of 8.12E+11.
        $this->assertSame('081234567890', $rows[0][3]);
    }

    public function test_the_guide_sheet_is_never_read_as_the_data_sheet(): void
    {
        $path = $this->temp('xlsx');
        (new ContactTemplateWriter)->writeXlsx($path);

        $reader = ContactFileReader::make($path, 'xlsx');
        $rowText = implode(' ', array_map('strval', array_merge(...iterator_to_array($reader->rows()))));

        $this->assertStringNotContainsString('PANDUAN', $rowText);
    }

    public function test_csv_template_round_trips(): void
    {
        $path = $this->temp('csv');
        (new ContactTemplateWriter)->writeCsv($path);

        $reader = ContactFileReader::make($path, 'csv');

        $this->assertSame(0, $reader->headerIndex());
        $this->assertSame(['email *', 'name', 'company', 'phone'], $reader->headers());
        $this->assertCount(5, iterator_to_array($reader->rows()));
    }

    public function test_csv_delimiter_is_detected(): void
    {
        $path = $this->temp('csv');
        file_put_contents($path, "email;name\nraka@example.test;Raka\n");

        $reader = ContactFileReader::make($path, 'csv');

        $this->assertSame(['email', 'name'], $reader->headers());
        $this->assertSame(['raka@example.test', 'Raka'], iterator_to_array($reader->rows())[0]);
    }

    public function test_xlsx_values_become_plain_strings(): void
    {
        $path = $this->temp('xlsx');
        $options = new Options;
        $writer = new Writer($options);
        $writer->openToFile($path);
        $dateStyle = (new Style)->setFormat('yyyy-mm-dd');
        $writer->addRow(Row::fromValues(['email', 'phone', 'joined']));
        $writer->addRow(Row::fromValuesWithStyles(
            ['raka@example.test', 81234567890, new DateTimeImmutable('2026-11-27')],
            columnStyles: [2 => $dateStyle]
        ));
        $writer->addRow(Row::fromValuesWithStyles(
            ['sinta@example.test', 81234567891, new DateTimeImmutable('2026-11-28')],
            columnStyles: [2 => $dateStyle]
        ));
        $writer->close();

        $reader = ContactFileReader::make($path, 'xlsx');
        $rows = iterator_to_array($reader->rows());

        $this->assertSame('81234567890', $rows[0][1]);
        $this->assertSame('2026-11-27', $rows[0][2]);
    }

    public function test_a_selected_sheet_is_used(): void
    {
        $path = $this->temp('xlsx');
        $writer = new Writer(new Options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Januari');
        $writer->addRow(Row::fromValues(['email', 'name']));
        $writer->addRow(Row::fromValues(['a@example.test', 'A']));
        $second = $writer->addNewSheetAndMakeItCurrent();
        $second->setName('Februari');
        $writer->addRow(Row::fromValues(['email', 'name']));
        $writer->addRow(Row::fromValues(['b@example.test', 'B']));
        $writer->close();

        $reader = ContactFileReader::make($path, 'xlsx');
        $reader->useSheet('Februari');

        $rows = iterator_to_array($reader->rows());
        $this->assertSame('b@example.test', $rows[0][0]);
    }

    public function test_header_keys_are_slugged(): void
    {
        $this->assertSame('email', ContactFileReader::headerKey('Email *'));
        $this->assertSame('company_name', ContactFileReader::headerKey('Company Name'));
        $this->assertSame('nama_lengkap', ContactFileReader::headerKey('Nama Lengkap'));
    }
}
