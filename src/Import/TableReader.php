<?php

declare(strict_types=1);

namespace TaxBridge\Import;

use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * Reads .csv, .xlsx and .xls into a plain table and finds the header row.
 * Result: ['headers' => string[], 'headerRow' => int, 'rows' => [['row' => int, 'cells' => array<int, mixed>]], 'sheet' => ?string]
 */
final class TableReader
{
    public const MAX_ROWS = 20000;

    public function read(string $path, string $originalName = ''): array
    {
        $ext = strtolower(pathinfo($originalName !== '' ? $originalName : $path, PATHINFO_EXTENSION));
        $grid = match ($ext) {
            'csv', 'txt' => $this->readCsv($path),
            'xlsx', 'xls', 'ods' => $this->readSpreadsheet($path),
            default => throw new RuntimeException("Unsupported file type .$ext. Upload .xlsx, .xls or .csv."),
        };
        return $this->toTable($grid['rows'], $grid['sheet']);
    }

    /** @return array{rows: array<int, array<int, mixed>>, sheet: ?string} */
    private function readCsv(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException('Could not read the file.');
        }
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw; // UTF-8 BOM
        if (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF")) {
            $raw = mb_convert_encoding(substr($raw, 2), 'UTF-8', str_starts_with($raw, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE');
        } elseif (!mb_check_encoding($raw, 'UTF-8')) {
            // Older Arabic Windows exports are often Windows-1256.
            $converted = @iconv('Windows-1256', 'UTF-8//TRANSLIT', $raw);
            $raw = $converted !== false ? $converted : mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $firstLine = strtok($raw, "\n") ?: '';
        $delims = [',' => substr_count($firstLine, ','), ';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t"), '|' => substr_count($firstLine, '|')];
        arsort($delims);
        $delim = (string) array_key_first($delims);

        $fh = fopen('php://memory', 'r+');
        fwrite($fh, $raw);
        rewind($fh);
        $rows = [];
        while (($r = fgetcsv($fh, null, $delim, '"', '')) !== false) {
            $rows[] = $r;
            if (count($rows) > self::MAX_ROWS) {
                throw new RuntimeException('The file has more than ' . self::MAX_ROWS . ' rows. Split it into smaller files.');
            }
        }
        fclose($fh);
        return ['rows' => $rows, 'sheet' => null];
    }

    /** @return array{rows: array<int, array<int, mixed>>, sheet: ?string} */
    private function readSpreadsheet(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);
        // Use the first sheet that has data.
        foreach ($book->getWorksheetIterator() as $sheet) {
            if ($sheet->getHighestDataRow() > 1) {
                if ($sheet->getHighestDataRow() > self::MAX_ROWS) {
                    throw new RuntimeException('The sheet has more than ' . self::MAX_ROWS . ' rows. Split it into smaller files.');
                }
                // Calculated values, raw (unformatted) so dates stay as Excel serials and numbers keep precision.
                $rows = $sheet->toArray(null, true, false, false);
                return ['rows' => $rows, 'sheet' => $sheet->getTitle()];
            }
        }
        return ['rows' => [], 'sheet' => null];
    }

    private function toTable(array $grid, ?string $sheet): array
    {
        $headerIdx = $this->findHeaderRow($grid);
        if ($headerIdx === null) {
            throw new RuntimeException('Could not find a header row. The file needs a row of column names above the data.');
        }
        $headers = [];
        $seen = [];
        foreach ($grid[$headerIdx] as $i => $h) {
            $name = trim((string) ($h ?? ''));
            if ($name === '') {
                $name = 'Column ' . ($i + 1);
            }
            $base = $name;
            $n = 2;
            while (isset($seen[mb_strtolower($name)])) {
                $name = $base . ' (' . $n++ . ')';
            }
            $seen[mb_strtolower($name)] = true;
            $headers[$i] = $name;
        }
        $rows = [];
        for ($r = $headerIdx + 1; $r < count($grid); $r++) {
            $cells = $grid[$r];
            $nonEmpty = array_filter($cells, fn ($c) => $c !== null && trim((string) $c) !== '');
            if ($nonEmpty === []) {
                continue;
            }
            $rows[] = ['row' => $r + 1, 'cells' => array_values(array_pad($cells, count($headers), null))];
        }
        return ['headers' => array_values($headers), 'headerRow' => $headerIdx + 1, 'rows' => $rows, 'sheet' => $sheet];
    }

    /** First row (in the top 15) with at least 3 text cells and mostly text: titles and blank rows above it are skipped. */
    private function findHeaderRow(array $grid): ?int
    {
        $limit = min(15, count($grid));
        for ($r = 0; $r < $limit; $r++) {
            $cells = array_filter($grid[$r] ?? [], fn ($c) => $c !== null && trim((string) $c) !== '');
            if (count($cells) < 3) {
                continue;
            }
            $text = array_filter($cells, fn ($c) => !is_numeric(str_replace(',', '', (string) $c)));
            if (count($text) / count($cells) >= 0.6) {
                return $r;
            }
        }
        return null;
    }
}
