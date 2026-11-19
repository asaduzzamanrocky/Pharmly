<?php

namespace App\Services\Import;

use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/** Reads a CSV or XLSX file as rows keyed by the header text (first row), one row at a time (never the whole file in memory). */
final class RowReader
{
    public static function typeOf(string $fileName): ?string
    {
        return match (strtolower(pathinfo($fileName, PATHINFO_EXTENSION))) {
            'csv', 'txt' => 'csv',
            'xlsx' => 'xlsx',
            default => null,
        };
    }

    /**
     * What is in the file, without reading all of it: sheets (xlsx), columns, the number of data rows and the first rows.
     *
     * @return array{type:string,sheets:list<string>,sheet:?string,columns:list<string>,rows:int,sample:list<array<string,string>>}
     */
    public static function inspect(string $path, string $type, ?string $sheet = null, int $sample = 5): array
    {
        $sheets = $type === 'xlsx' ? self::sheetNames($path) : [];
        $sheet = $type === 'xlsx' ? ($sheet ?? ($sheets[0] ?? null)) : null;
        $columns = [];
        $rows = 0;
        $samples = [];

        foreach (self::rows($path, $type, $sheet, $columns) as [, $row]) {
            $rows++;
            if (count($samples) < $sample) {
                $samples[] = $row;
            }
        }

        return ['type' => $type, 'sheets' => $sheets, 'sheet' => $sheet, 'columns' => $columns, 'rows' => $rows, 'sample' => $samples];
    }

    /** @return list<string> */
    public static function sheetNames(string $path): array
    {
        $reader = new XlsxReader;
        $reader->open($path);
        $names = [];
        foreach ($reader->getSheetIterator() as $s) {
            $names[] = $s->getName();
        }
        $reader->close();

        return $names;
    }

    /**
     * @param  list<string>  $columns  filled with the header row
     * @return \Generator<int,array{0:int,1:array<string,string>}> line number (1 = header) and the row
     */
    public static function rows(string $path, string $type, ?string $sheet, array &$columns): \Generator
    {
        $columns = [];
        $reader = $type === 'xlsx' ? new XlsxReader : new CsvReader;
        $reader->open($path);
        $line = 0;

        try {
            foreach ($reader->getSheetIterator() as $s) {
                if ($type === 'xlsx' && $sheet !== null && $s->getName() !== $sheet) {
                    continue;
                }
                foreach ($s->getRowIterator() as $row) {
                    $line++;
                    $cells = array_map(fn ($c) => self::text($c), $row->toArray());
                    if ($line === 1) {
                        $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cells[0] ?? '');
                        $columns = self::uniqueHeaders($cells);

                        continue;
                    }
                    if (count(array_filter($cells, fn ($c) => $c !== '')) === 0) {
                        continue;   // a blank line
                    }
                    $out = [];
                    foreach ($columns as $i => $name) {
                        $out[$name] = $cells[$i] ?? '';
                    }
                    yield [$line, $out];
                }
                break;   // one sheet only
            }
        } finally {
            $reader->close();
        }
    }

    private static function text(mixed $v): string
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if (is_float($v) && floor($v) === $v && abs($v) < 1e15) {
            return (string) (int) $v;
        }

        return trim((string) $v);
    }

    /** @return list<string> */
    private static function uniqueHeaders(array $cells): array
    {
        $out = [];
        $seen = [];
        foreach ($cells as $i => $c) {
            $name = trim((string) $c) === '' ? 'column '.($i + 1) : trim((string) $c);
            $k = mb_strtolower($name);
            $seen[$k] = ($seen[$k] ?? 0) + 1;
            $out[] = $seen[$k] > 1 ? $name.' ('.$seen[$k].')' : $name;
        }

        return $out;
    }
}
