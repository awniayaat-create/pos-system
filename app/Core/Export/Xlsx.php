<?php

namespace App\Core\Export;

use RuntimeException;
use ZipArchive;

/**
 * A small Excel (.xlsx) writer for reports: several sheets of rows, numbers kept as numbers,
 * a bold header row, right-to-left sheets for Arabic and Kurdish. No formulas or styles beyond that.
 *
 *     $xlsx = (new Xlsx(rtl: true))->sheet('Sales', ['Date', 'Total'], [['2026-12-01', 25000]]);
 *     return $xlsx->download('sales.xlsx');
 */
class Xlsx
{
    /** @var list<array{name: string, head: list<string>, rows: list<list<mixed>>, widths: list<int>}> */
    private array $sheets = [];

    public function __construct(private bool $rtl = false) {}

    /** @param  list<list<string|int|float|null>>  $rows */
    public function sheet(string $name, array $head, array $rows): static
    {
        // Excel: at most 31 characters, none of []:*?/\ and unique names.
        $name = mb_substr(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $name), 0, 31) ?: 'Sheet';
        $taken = array_column($this->sheets, 'name');
        $base = $name;
        for ($i = 2; in_array($name, $taken, true); $i++) {
            $name = mb_substr($base, 0, 28).' '.$i;
        }

        $widths = [];
        foreach ([$head, ...$rows] as $row) {
            foreach (array_values($row) as $c => $value) {
                $widths[$c] = max($widths[$c] ?? 8, min(60, mb_strlen((string) $value) + 2));
            }
        }
        $this->sheets[] = ['name' => $name, 'head' => array_values($head), 'rows' => array_map('array_values', $rows), 'widths' => $widths];

        return $this;
    }

    /** Writes the workbook to a file. */
    public function save(string $path): void
    {
        if ($this->sheets === []) {
            $this->sheet('Sheet1', [], []);
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot write $path");
        }
        $n = count($this->sheets);
        $zip->addFromString('[Content_Types].xml', $this->contentTypes($n));
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels($n));
        $zip->addFromString('xl/styles.xml', $this->styles());
        foreach ($this->sheets as $i => $sheet) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $this->worksheet($sheet));
        }
        $zip->close();
    }

    /** The workbook as a download response. */
    public function download(string $filename)
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->save($path);

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private function worksheet(array $sheet): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"'.($this->rtl ? ' rightToLeft="1"' : '').'>'
            .($sheet['head'] ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>' : '')
            .'</sheetView></sheetViews>';
        if ($sheet['widths']) {
            $xml .= '<cols>';
            foreach ($sheet['widths'] as $c => $w) {
                $xml .= '<col min="'.($c + 1).'" max="'.($c + 1).'" width="'.$w.'" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }
        $xml .= '<sheetData>';
        $r = 0;
        if ($sheet['head']) {
            $xml .= $this->row(++$r, $sheet['head'], 1);
        }
        foreach ($sheet['rows'] as $row) {
            $xml .= $this->row(++$r, $row, 0);
        }

        return $xml.'</sheetData></worksheet>';
    }

    private function row(int $r, array $cells, int $style): string
    {
        $xml = '<row r="'.$r.'">';
        foreach ($cells as $c => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $ref = self::column($c).$r;
            $s = $style ? ' s="'.$style.'"' : '';
            if (is_int($value) || is_float($value)) {
                $xml .= '<c r="'.$ref.'"'.$s.'><v>'.$value.'</v></c>';
            } else {
                $xml .= '<c r="'.$ref.'"'.$s.' t="inlineStr"><is><t xml:space="preserve">'.self::escape((string) $value).'</t></is></c>';
            }
        }

        return $xml.'</row>';
    }

    /** 0 => A, 25 => Z, 26 => AA */
    public static function column(int $index): string
    {
        $name = '';
        for ($i = $index + 1; $i > 0; $i = intdiv($i - 1, 26)) {
            $name = chr(65 + ($i - 1) % 26).$name;
        }

        return $name;
    }

    private static function escape(string $s): string
    {
        // Control characters are not allowed in XML.
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '';

        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function contentTypes(int $n): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($i = 1; $i <= $n; $i++) {
            $xml .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return $xml.'</Types>';
    }

    private function workbook(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<bookViews><workbookView/></bookViews><sheets>';
        foreach ($this->sheets as $i => $sheet) {
            $xml .= '<sheet name="'.self::escape($sheet['name']).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>';
        }

        return $xml.'</sheets></workbook>';
    }

    private function workbookRels(int $n): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        for ($i = 1; $i <= $n; $i++) {
            $xml .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }

        return $xml.'<Relationship Id="rId'.($n + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFEEF2FF"/></patternFill></fill></fills>'
            .'<borders count="1"><border/></borders>'
            .'<cellStyleXfs count="1"><xf/></cellStyleXfs>'
            .'<cellXfs count="2"><xf/><xf fontId="1" fillId="2" applyFont="1" applyFill="1"/></cellXfs>'
            .'</styleSheet>';
    }
}
