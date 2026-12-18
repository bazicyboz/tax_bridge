<?php

declare(strict_types=1);

namespace TaxBridge\Tests;

use PHPUnit\Framework\TestCase;
use TaxBridge\Domain\Codes;
use TaxBridge\Import\ColumnMapper;
use TaxBridge\Import\InvoiceAssembler;
use TaxBridge\Import\TableReader;

final class ImportTest extends TestCase
{
    use Pipeline;

    public function testCsvGroupsLinesIntoInvoices(): void
    {
        $r = self::runFile('invoices-valid.csv');
        $this->assertSame(['INV-2026-0101', 'INV-2026-0102', 'INV-2026-0103', 'CN-2026-0007'], array_keys($r));
        $this->assertCount(2, $r['INV-2026-0101']['invoice']->lines);
        $this->assertSame('2026-12-15', $r['INV-2026-0101']['invoice']->issueDate);
        $this->assertSame(Codes::TYPE_CREDIT_NOTE, $r['CN-2026-0007']['invoice']->typeCode);
        $this->assertSame('INV-2026-0101', $r['CN-2026-0007']['invoice']->precedingInvoiceNumber);
    }

    public function testExcelWithTitleRowPercentCellsAndZohoPreset(): void
    {
        $table = (new TableReader())->read(self::samples('zoho-books-export.xlsx'), 'zoho-books-export.xlsx');
        $this->assertSame(3, $table['headerRow']);
        $mapper = new ColumnMapper();
        $this->assertSame('zoho_books', $mapper->detectPreset($table['headers']));
        $r = self::runFile('zoho-books-export.xlsx');
        $inv = $r['ZB-1001']['invoice'];
        $this->assertSame('2026-12-14', $inv->issueDate);
        $this->assertSame('5.00', $inv->lines[0]->vatRate, 'A 5% cell stored as 0.05 is read as 5');
        $this->assertSame('مؤسسة النخيل للتجارة', $r['ZB-1002']['invoice']->buyer->name);
        $this->assertSame([], self::errorIds($r['ZB-1001']['findings']));
    }

    public function testMapperUsesSynonymsAndSampleValues(): void
    {
        $headers = ['Bill No', 'Client', 'Tax Reg', 'Qty', 'Rate', 'Place of supply'];
        $rows = [['row' => 2, 'cells' => ['B-1', 'Acme', '100987654300003', '2', '10', 'Dubai']]];
        $map = (new ColumnMapper())->suggest($headers, $rows);
        $this->assertSame('invoice_number', $map[0]);
        $this->assertSame('buyer_name', $map[1]);
        $this->assertSame('buyer_trn', $map[2], 'A column of 15-digit TRNs is recognised by its values');
        $this->assertSame('quantity', $map[3]);
        $this->assertSame('unit_price', $map[4]);
        $this->assertSame('buyer_emirate', $map[5]);
    }

    public function testAmbiguousAndUnreadableDatesAreReported(): void
    {
        $table = ['headers' => ['Invoice No', 'Date', 'Item', 'Qty', 'Price'], 'rows' => [
            ['row' => 2, 'cells' => ['A-1', '03/04/2026', 'x', '1', '10']],
            ['row' => 3, 'cells' => ['A-2', 'next tuesday', 'x', '1', '10']],
        ]];
        $inv = (new InvoiceAssembler())->assemble($table, [0 => 'invoice_number', 1 => 'issue_date', 2 => 'item_name', 3 => 'quantity', 4 => 'unit_price']);
        $this->assertSame('2026-04-03', $inv[0]->issueDate, 'Day first, as UAE exports are');
        $this->assertSame('ambiguous_date', $inv[0]->importIssues[0]['problem']);
        $this->assertSame('not_a_date', $inv[1]->importIssues[0]['problem']);
    }

    public function testCsvWithSemicolonsAndBom(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'tb') . '.csv';
        file_put_contents($f, "\xEF\xBB\xBFInvoice Number;Customer;Qty;Price\nX-1;Acme;1;10,5\n");
        $t = (new TableReader())->read($f, 'x.csv');
        unlink($f);
        $this->assertSame(['Invoice Number', 'Customer', 'Qty', 'Price'], $t['headers']);
        $this->assertSame('X-1', $t['rows'][0]['cells'][0]);
    }
}
