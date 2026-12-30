<?php

namespace App\Core\Import;

use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Reads the first sheet of an Excel (.xlsx) or CSV file as rows of text. The file comes from outside: it is never
 * unpacked to disk, nothing in it is run or fetched, and it is refused when it opens to more than it should.
 */
class SheetReader
{
    private const MAX_UNPACKED = 25_000_000;

    /**
     * @return list<list<string>> rows with their empty cells, blank rows left out
     *
     * @throws RuntimeException when it is not a sheet
     */
    public function rows(string $file, int $max = 2000, int $columns = 30): array
    {
        $head = (string) file_get_contents($file, length: 4);

        return $head === "PK\x03\x04" ? $this->xlsx($file, $max, $columns) : $this->csv($file, $max, $columns);
    }

    private function csv(string $file, int $max, int $columns): array
    {
        $text = (string) file_get_contents($file, length: self::MAX_UNPACKED);
        if (str_starts_with($text, "\xFF\xFE")) {
            $text = mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE'); // Excel's "Unicode text"
        }
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (str_contains($text, "\0") || ! mb_check_encoding($text, 'UTF-8')) {
            throw new RuntimeException('not a sheet');
        }
        $first = strtok($text, "\n") ?: '';
        $by = collect([',', ';', "\t"])->sortByDesc(fn ($c) => substr_count($first, $c))->first();
        $in = fopen('php://temp', 'r+b');
        fwrite($in, $text);
        rewind($in);
        $rows = [];
        while (count($rows) < $max && ($row = fgetcsv($in, null, $by, '"', '')) !== false) {
            $row = array_map(fn ($v) => trim((string) $v), array_slice($row, 0, $columns));
            if (implode('', $row) !== '') {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function xlsx(string $file, int $max, int $columns): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('not a sheet');
        }
        try {
            $shared = $this->shared($this->part($zip, 'xl/sharedStrings.xml'));
            $sheet = $this->part($zip, $this->firstSheet($zip)) ?? throw new RuntimeException('no sheet');

            return $this->sheet($sheet, $shared, $max, $columns);
        } finally {
            $zip->close();
        }
    }

    private function firstSheet(ZipArchive $zip): string
    {
        $book = $this->part($zip, 'xl/workbook.xml');
        $rels = $this->part($zip, 'xl/_rels/workbook.xml.rels');
        if ($book && $rels && preg_match('/<(?:\w+:)?sheet\b[^>]*\br:id="([^"]+)"/', $book, $m) && preg_match('/<Relationship\b[^>]*\bId="'.preg_quote($m[1], '/').'"[^>]*>/', $rels, $rel) && preg_match('/\bTarget="([^"]+)"/', $rel[0], $target)) {
            return str_starts_with($target[1], '/') ? ltrim($target[1], '/') : 'xl/'.$target[1];
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function part(ZipArchive $zip, string $name): ?string
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return null;
        }
        // The size a zip states can lie: read no more than the limit either way.
        $text = $stat['size'] > self::MAX_UNPACKED ? false : $zip->getFromName($name, self::MAX_UNPACKED);
        if ($text === false || stripos($text, '<!DOCTYPE') !== false) {
            throw new RuntimeException('not a plain sheet');
        }

        return $text;
    }

    /** @return list<string> */
    private function shared(?string $xml): array
    {
        $out = [];
        if ($xml === null) {
            return $out;
        }
        $r = $this->open($xml);
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'si') {
                $out[] = $this->text($r);
            }
        }

        return $out;
    }

    /** The words inside an element, all its runs together, without how they are pronounced. */
    private function text(XMLReader $r): string
    {
        if ($r->isEmptyElement) {
            return '';
        }
        $depth = $r->depth;
        $text = '';
        $on = false;
        while ($r->read() && $r->depth > $depth) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                $on = $r->localName === 't';
            } elseif ($on && in_array($r->nodeType, [XMLReader::TEXT, XMLReader::CDATA, XMLReader::SIGNIFICANT_WHITESPACE], true)) {
                $text .= $r->value;
            }
        }

        return $text;
    }

    private function sheet(string $xml, array $shared, int $max, int $columns): array
    {
        $rows = [];
        $row = null;
        $r = $this->open($xml);
        while (count($rows) < $max && $r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'row') {
                $row = [];
            } elseif ($row !== null && $r->nodeType === XMLReader::ELEMENT && $r->localName === 'c') {
                $col = $this->index((string) $r->getAttribute('r')) ?? count($row);
                $type = $r->getAttribute('t');
                $value = $type === 'inlineStr' ? $this->text($r) : $this->value($r);
                if ($type === 's') {
                    $value = $shared[(int) $value] ?? '';
                } elseif ($type === null && is_numeric($value) && preg_match('/e/i', $value)) {
                    $value = number_format((float) $value, 0, '.', '');
                }
                if ($col < $columns) {
                    $row[$col] = trim($value);
                }
            } elseif ($row !== null && $r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'row') {
                if (implode('', $row) !== '') {
                    $last = max(array_keys($row));
                    $rows[] = array_map(fn ($i) => $row[$i] ?? '', range(0, $last));
                }
                $row = null;
            }
        }

        return $rows;
    }

    /** The <v> of a cell (a formula's last result, never the formula). */
    private function value(XMLReader $r): string
    {
        if ($r->isEmptyElement) {
            return '';
        }
        $depth = $r->depth;
        $value = '';
        $on = false;
        while ($r->read() && $r->depth > $depth) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                $on = $r->localName === 'v';
            } elseif ($on && $r->nodeType === XMLReader::TEXT) {
                $value .= $r->value;
            }
        }

        return $value;
    }

    private function open(string $xml): XMLReader
    {
        $r = new XMLReader;
        $r->XML($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $r;
    }

    /** "C7" => 2 */
    private function index(string $ref): ?int
    {
        if (! preg_match('/^([A-Z]{1,3})\d+$/', $ref, $m)) {
            return null;
        }
        $n = 0;
        foreach (str_split($m[1]) as $c) {
            $n = $n * 26 + ord($c) - 64;
        }

        return $n - 1;
    }
}
