<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Thin wrapper over OpenSpout: streaming read/write of real .xlsx workbooks with constant memory.
 */
class Spreadsheet
{
    /** Normalise a header cell to a key: "Date of Birth" → "date_of_birth". */
    public static function key(mixed $header): string
    {
        return Str::of((string) $header)->trim()->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();
    }

    /**
     * Read a workbook's first sheet.
     *
     * @return array{headers: list<string>, rows: list<array{line:int, values: array<string,string>}>}
     */
    public static function read(string $path, int $maxRows = 20000): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $reader = $ext === 'csv' ? new CsvReader : new XlsxReader;
        $reader->open($path);
        $headers = [];
        $rows = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $line = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $cells = array_map([self::class, 'cell'], $row->toArray());
                    if (! $headers) {
                        $headers = array_map([self::class, 'key'], $cells);
                        if (! array_filter($headers)) {
                            throw new RuntimeException('The first row must contain column headings.');
                        }

                        continue;
                    }
                    if (! array_filter($cells, fn ($c) => $c !== '')) {
                        continue;
                    }
                    if (count($rows) >= $maxRows) {
                        throw new RuntimeException("The file has more than {$maxRows} rows. Split it into smaller files.");
                    }
                    $values = [];
                    foreach ($headers as $i => $h) {
                        if ($h !== '') {
                            $values[$h] = $cells[$i] ?? '';
                        }
                    }
                    $rows[] = ['line' => $line, 'values' => $values];
                }
                break; // first sheet only
            }
        } finally {
            $reader->close();
        }
        if (! $headers) {
            throw new RuntimeException('The file is empty.');
        }

        return ['headers' => array_values(array_filter($headers)), 'rows' => $rows];
    }

    private static function cell(mixed $v): string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format($v->format('H:i:s') === '00:00:00' ? 'Y-m-d' : 'Y-m-d H:i');
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        if (is_float($v) && floor($v) === $v && abs($v) < 1e15) {
            return (string) (int) $v;
        }

        return trim((string) $v);
    }

    /**
     * Write a workbook. $rows may be any iterable (generator / lazy collection) of value lists.
     *
     * @param  list<string>  $headers
     */
    public static function write(string $path, array $headers, iterable $rows, array $widths = []): string
    {
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $options = new Options;
        foreach ($headers as $i => $h) {
            $options->setColumnWidth((float) ($widths[$i] ?? max(12, min(60, mb_strlen($h) + 4))), $i + 1);
        }
        $writer = new Writer($options);
        $writer->openToFile($path);
        $bold = (new Style)->withFontBold(true)->withBackgroundColor('E7ECF5');
        $writer->addRow(Row::fromValuesWithStyle($headers, $bold));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues(array_map(fn ($v) => $v instanceof DateTimeInterface ? Format::dateTime($v) : (is_bool($v) ? ($v ? 'Yes' : 'No') : $v), array_values($row))));
        }
        $writer->close();

        return $path;
    }

    /**
     * Write a workbook with several named sheets.
     *
     * @param  array<string, array{headers: list<string>, rows: iterable, widths?: list<float|int>, wrap?: bool}>  $sheets
     */
    public static function writeWorkbook(string $path, array $sheets): string
    {
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $writer = new Writer(new Options);
        $writer->openToFile($path);
        $bold = (new Style)->withFontBold(true)->withBackgroundColor('E7ECF5');
        $wrap = (new Style)->withShouldWrapText(true);
        $first = true;
        foreach ($sheets as $name => $sheet) {
            $current = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $first = false;
            $current->setName(mb_substr($name, 0, 31));
            foreach ($sheet['headers'] as $i => $h) {
                $current->setColumnWidth((float) ($sheet['widths'][$i] ?? max(12, min(60, mb_strlen((string) $h) + 4))), $i + 1);
            }
            if ($sheet['headers']) {
                $writer->addRow(Row::fromValuesWithStyle($sheet['headers'], $bold));
            }
            foreach ($sheet['rows'] as $row) {
                $values = array_map(fn ($v) => $v instanceof DateTimeInterface ? Format::dateTime($v) : (is_bool($v) ? ($v ? 'Yes' : 'No') : $v), array_values($row));
                $writer->addRow(($sheet['wrap'] ?? false) ? Row::fromValuesWithStyle($values, $wrap) : Row::fromValues($values));
            }
        }
        $writer->close();

        return $path;
    }

    /**
     * Read every sheet of an .xlsx workbook as raw rows (lists of cell strings), keyed by normalised sheet name.
     *
     * @return array<string, list<array{line: int, cells: list<string>}>>
     */
    public static function readWorkbook(string $path, int $maxRows = 5000): array
    {
        $reader = new XlsxReader;
        $reader->open($path);
        $out = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $rows = [];
                $line = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $cells = array_map([self::class, 'cell'], $row->toArray());
                    if (! array_filter($cells, fn ($c) => $c !== '')) {
                        continue;
                    }
                    if (count($rows) >= $maxRows) {
                        throw new RuntimeException("Sheet \"{$sheet->getName()}\" has more than {$maxRows} rows.");
                    }
                    $rows[] = ['line' => $line, 'cells' => $cells];
                }
                $out[self::key($sheet->getName())] = $rows;
            }
        } finally {
            $reader->close();
        }

        return $out;
    }

    /** Build a workbook in a temp file and send it as a download (deleted after sending). */
    public static function download(string $filename, array $headers, iterable $rows, array $widths = []): BinaryFileResponse
    {
        $tmp = storage_path('app/private/tmp/'.Str::uuid().'.xlsx');
        self::write($tmp, $headers, $rows, $widths);

        return response()->download($tmp, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** Parse common yes/no spellings. */
    public static function bool(?string $v, bool $default = false): bool
    {
        $v = strtolower(trim((string) $v));
        if ($v === '') {
            return $default;
        }

        return in_array($v, ['1', 'y', 'yes', 'true', 'active', 'on'], true);
    }
}
