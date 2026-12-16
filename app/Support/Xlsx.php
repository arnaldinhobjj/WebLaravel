<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * A one-sheet Excel workbook from a header line and rows, with no library:
 * an .xlsx file is a zip of a few XML files. Whole numbers and decimals
 * become numbers; everything else stays text, so nothing is ever run as a
 * formula.
 */
class Xlsx
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string|int|float|null>>  $rows
     */
    public static function make(string $sheetName, array $headings, iterable $rows): string
    {
        $sheetRows = '<row r="1">'.self::cells($headings, 1, bold: true).'</row>';
        $number = 1;
        foreach ($rows as $row) {
            $number++;
            $sheetRows .= '<row r="'.$number.'">'.self::cells($row, $number).'</row>';
        }

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Couldn’t make the spreadsheet.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.self::escape(self::sheetName($sheetName)).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>'.$sheetRows.'</sheetData></worksheet>');
        $zip->close();

        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    /**
     * @param  list<string|int|float|null>  $values
     */
    private static function cells(array $values, int $row, bool $bold = false): string
    {
        $cells = '';
        foreach (array_values($values) as $index => $value) {
            $reference = self::column($index).$row;
            $value = (string) $value;
            if (! $bold && preg_match('/^-?(0|[1-9]\d{0,14})(\.\d+)?$/', $value) === 1) {
                $cells .= '<c r="'.$reference.'"><v>'.$value.'</v></c>';
            } elseif ($value !== '') {
                // Csv::safe() put a quote before values a spreadsheet would run; a text cell never runs, so it goes.
                $text = preg_match("/^'[=+\\-@\t\r]/", $value) === 1 ? substr($value, 1) : $value;
                $cells .= '<c r="'.$reference.'" t="inlineStr"'.($bold ? ' s="1"' : '').'><is><t xml:space="preserve">'.self::escape($text).'</t></is></c>';
            }
        }

        return $cells;
    }

    /**
     * 0 is A, 25 is Z, 26 is AA.
     */
    private static function column(int $index): string
    {
        $name = '';
        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = chr(65 + ($index - 1) % 26).$name;
        }

        return $name;
    }

    private static function sheetName(string $name): string
    {
        return mb_substr(trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name)) ?: 'Sheet1', 0, 31);
    }

    private static function escape(string $text): string
    {
        // Control characters other than tab and newlines aren't allowed in XML.
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text) ?? '';

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
