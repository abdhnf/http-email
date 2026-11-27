<?php

namespace App\Contacts;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\CSV\Options as CsvOptions;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Builds the spreadsheet people download before importing contacts: a styled,
 * self-explanatory template with example rows and a guide sheet.
 *
 * Colours come from the dashboard tokens (resources/css/app.css) so the file
 * looks like the rest of mailroute.
 */
final class ContactTemplateWriter
{
    public const COLUMNS = [
        ['key' => 'email', 'header' => 'email *', 'width' => 38.0, 'custom' => false, 'example' => 'raka@contoh.test'],
        ['key' => 'name', 'header' => 'name', 'width' => 28.0, 'custom' => false, 'example' => 'Raka Pratama'],
        ['key' => 'company', 'header' => 'company', 'width' => 28.0, 'custom' => true, 'example' => 'Lumen Nusantara'],
        ['key' => 'phone', 'header' => 'phone', 'width' => 20.0, 'custom' => true, 'example' => '081234567890'],
    ];

    private const EXAMPLES = [
        ['raka@contoh.test', 'Raka Pratama', 'Lumen Nusantara', '081234567890'],
        ['sinta@contoh.test', 'Sinta Wulandari', 'Lumen Nusantara', '081298765432'],
        ['budi@contoh.test', 'Budi Santoso', 'Studio Reka', '081211112222'],
        ['dewi@contoh.test', 'Dewi Lestari', 'Karya Digital', '081233334444'],
        ['rian@contoh.test', 'Rian Pratama', 'Karya Digital', '081255556666'],
    ];

    private const INK = '0F172A';
    private const ACCENT = '1677FF';
    private const ACCENT_SOFT = 'E8F1FF';
    private const ACCENT_TEXT = '0F62E0';
    private const ZEBRA = 'F8FAFC';
    private const LINE = 'E2E8F0';
    private const MUTED = '64748B';
    private const HEADER_BORDER = '334155';

    public function writeXlsx(string $path): void
    {
        $options = new XlsxOptions;
        $options->DEFAULT_ROW_STYLE = (new Style)->setFontName('Calibri')->setFontSize(11);
        // Banner spans the four data columns of the contact sheet.
        $options->mergeCells(0, 1, count(self::COLUMNS) - 1, 1);

        $writer = new XlsxWriter($options);
        $writer->openToFile($path);

        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Kontak');

        $view = new SheetView;
        $view->setFreezeRow(3); // banner + header stay visible
        $sheet->setSheetView($view);

        foreach (self::COLUMNS as $index => $column) {
            $sheet->setColumnWidth($column['width'], $index);
        }

        $writer->addRow($this->bannerRow());
        $writer->addRow($this->headerRow());

        foreach (self::EXAMPLES as $rowIndex => $values) {
            $writer->addRow($this->exampleRow($values, $rowIndex));
        }

        $sheet->setAutoFilter(new AutoFilter(0, 2, count(self::COLUMNS) - 1, 2));

        $guide = $writer->addNewSheetAndMakeItCurrent();
        $guide->setName('Panduan');
        $guide->setColumnWidth(22.0, 0);
        $guide->setColumnWidth(64.0, 1);
        $guide->setColumnWidth(28.0, 2);

        $guideView = new SheetView;
        $guideView->setFreezeRow(3);
        $guide->setSheetView($guideView);

        foreach ($this->guideRows() as $row) {
            $writer->addRow($row);
        }

        $writer->close();
    }

    public function writeCsv(string $path): void
    {
        $options = new CsvOptions;
        $options->FIELD_DELIMITER = ',';

        $writer = new CsvWriter($options);
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(array_column(self::COLUMNS, 'header')));

        foreach (self::EXAMPLES as $values) {
            $writer->addRow(Row::fromValues($values));
        }

        $writer->close();
    }

    /** @return list<string> */
    public function headers(): array
    {
        return array_column(self::COLUMNS, 'header');
    }

    private function bannerRow(): Row
    {
        $style = (new Style)
            ->setBackgroundColor(self::ACCENT_SOFT)
            ->setFontColor(self::ACCENT_TEXT)
            ->setFontItalic()
            ->setFontSize(10)
            ->setShouldWrapText()
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

        $banner = Cell::fromValue(
            'TEMPLATE IMPOR KONTAK  ·  kolom gelap = kolom dasar, kolom biru = variabel kustom ({{ key }}). '
            .'Baris contoh beralamat @contoh.test dilewati otomatis, jadi aman diunggah apa adanya.',
            $style
        );

        // The merged area needs cells of its own, otherwise it renders unfilled.
        return new Row(array_merge([$banner], array_fill(0, count(self::COLUMNS) - 1, Cell::fromValue('', $style))));
    }

    private function headerRow(): Row
    {
        $border = new Border(
            new BorderPart(Border::BOTTOM, self::HEADER_BORDER, Border::WIDTH_THIN, Border::STYLE_SOLID),
        );

        $base = (new Style)
            ->setBackgroundColor(self::INK)
            ->setFontColor(Color::WHITE)
            ->setFontBold()
            ->setFontSize(11)
            ->setBorder($border)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->setShouldWrapText();

        $custom = (new Style)
            ->setBackgroundColor(self::ACCENT)
            ->setFontColor(Color::WHITE)
            ->setFontBold()
            ->setFontSize(11)
            ->setBorder($border)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->setShouldWrapText();

        $cells = [];
        foreach (self::COLUMNS as $column) {
            $cells[] = Cell::fromValue($column['header'], $column['custom'] ? $custom : $base);
        }

        return new Row($cells);
    }

    /**
     * @param  list<string>  $values
     */
    private function exampleRow(array $values, int $index): Row
    {
        $border = new Border(
            new BorderPart(Border::LEFT, self::LINE, Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::RIGHT, self::LINE, Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::TOP, self::LINE, Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::BOTTOM, self::LINE, Border::WIDTH_THIN, Border::STYLE_SOLID),
        );

        $style = (new Style)
            ->setFontColor(self::MUTED)
            ->setFontItalic()
            ->setBorder($border)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
            // "@" keeps 0812… as text instead of 8.12E+11 when someone edits the row.
            ->setFormat('@');

        $phoneStyle = (clone $style)->setFontName('Consolas')->setFontSize(10)->setFontColor('0369A1');

        if ($index % 2 === 1) {
            $style = $style->setBackgroundColor(self::ZEBRA);
            $phoneStyle = $phoneStyle->setBackgroundColor(self::ZEBRA);
        }

        $cells = [];
        foreach ($values as $columnIndex => $value) {
            $isPhone = self::COLUMNS[$columnIndex]['key'] === 'phone';
            $cells[] = Cell::fromValue($value, $isPhone ? $phoneStyle : $style);
        }

        return new Row($cells);
    }

    /** @return list<Row> */
    private function guideRows(): array
    {
        $rows = [];

        $title = (new Style)
            ->setBackgroundColor(self::INK)
            ->setFontColor(Color::WHITE)
            ->setFontBold()
            ->setFontSize(13)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

        $rows[] = new Row([
            Cell::fromValue('PANDUAN IMPOR KONTAK', $title),
            Cell::fromValue('', $title),
            Cell::fromValue('', $title),
        ]);

        $headStyle = (new Style)
            ->setBackgroundColor(self::ACCENT_SOFT)
            ->setFontColor(self::ACCENT_TEXT)
            ->setFontBold()
            ->setBorder($this->lineBorder())
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

        $rows[] = new Row([
            Cell::fromValue('Kolom', $headStyle),
            Cell::fromValue('Aturan', $headStyle),
            Cell::fromValue('Contoh', $headStyle),
        ]);

        $body = (new Style)
            ->setFontSize(10)
            ->setBorder($this->lineBorder())
            ->setShouldWrapText()
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

        $keyStyle = (clone $body)->setFontBold()->setFontColor(self::ACCENT_TEXT);

        foreach (self::guide() as [$key, $rule, $example]) {
            $rows[] = new Row([
                Cell::fromValue($key, $keyStyle),
                Cell::fromValue($rule, $body),
                Cell::fromValue($example, $body),
            ]);
        }

        return $rows;
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    private static function guide(): array
    {
        return [
            ['email', 'Wajib. Satu alamat per baris. Baris tanpa alamat yang valid dilaporkan di ringkasan impor dan dilewati.', 'raka@contoh.test'],
            ['name', 'Opsional. Dipakai template sebagai {{ name }}. Kalau kosong, dipakai bagian depan alamat email.', 'Raka Pratama'],
            ['Kolom bebas', 'Kolom di sebelah kanan "name" otomatis tersimpan sebagai variabel kustom. Header "company" dipanggil {{ company }} atau {{ custom.company }}.', 'company, kota, plan'],
            ['Nomor telepon', 'Format kolomnya sebagai Text (atau awali dengan petik) supaya 0812… tidak berubah menjadi 8,12E+11.', '081234567890'],
            ['Baris contoh', 'Baris beralamat @contoh.test dilewati otomatis, jadi tidak ada alamat karangan yang ikut terimpor.', 'raka@contoh.test'],
            ['Batas file', 'Maksimal 50.000 baris dan 10 MB per file. Format .xlsx atau .csv; file .xls lama harus disimpan ulang sebagai .xlsx.', '—'],
            ['Duplikat', 'Alamat yang sudah ada dilewati, atau diperbarui kalau opsi "perbarui data yang ada" dicentang saat impor.', '—'],
            ['Satu alamat, satu kontak', 'Alamat disimpan lowercase, jadi Raka@… dan raka@… dianggap orang yang sama.', '—'],
            ['Unsubscribe', 'Status berhenti berlangganan hanya bisa lewat tautan di email, tidak lewat kolom di file ini.', '—'],
            ['Variabel template', '{{ email }}, {{ name }}, {{ company }}, {{ unsubscribe_url }}. Kolom lain mengikuti nama header yang di-slug.', 'Halo {{ name }}, ini untuk {{ company }}'],
        ];
    }

    private function lineBorder(): Border
    {
        return new Border(
            new BorderPart(Border::LEFT, self::LINE, Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::RIGHT, self::LINE, Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::TOP, self::LINE, Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::BOTTOM, self::LINE, Border::WIDTH_THIN, Border::STYLE_SOLID),
        );
    }
}
