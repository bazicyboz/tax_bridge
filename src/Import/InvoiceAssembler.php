<?php

declare(strict_types=1);

namespace TaxBridge\Import;

use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use TaxBridge\Domain\Codes;
use TaxBridge\Domain\Invoice;
use TaxBridge\Domain\InvoiceLine;
use TaxBridge\Support\Dec;

/**
 * Turns mapped spreadsheet rows into invoices. Works for one row per invoice
 * and one row per line: rows are grouped by invoice number, and a row with no
 * invoice number but line data belongs to the invoice above it.
 */
final class InvoiceAssembler
{
    private const DATE_FIELDS = ['issue_date', 'due_date', 'preceding_invoice_date'];
    /** @var array<int, bool> invoices whose type came from the file (typeCode has a default, so it can't be "set once" by emptiness) */
    private array $typeSet = [];

    private const NUMBER_FIELDS = ['exchange_rate', 'invoice_total', 'quantity', 'unit_price', 'line_discount', 'line_charge', 'line_net', 'vat_rate', 'vat_amount'];

    /**
     * @param array{headers: string[], rows: array} $table
     * @param array<int, string> $mapping column index => field key
     * @return Invoice[]
     */
    public function assemble(array $table, array $mapping): array
    {
        $this->typeSet = [];
        $fieldToCol = [];
        foreach ($mapping as $col => $field) {
            if ($field !== '' && !isset($fieldToCol[$field])) {
                $fieldToCol[$field] = (int) $col;
            }
        }
        $sourceColumns = [];
        foreach ($fieldToCol as $field => $col) {
            $sourceColumns[$field] = $table['headers'][$col] ?? $field;
        }

        /** @var array<string, Invoice> $invoices */
        $invoices = [];
        $current = null;
        $autoNumber = 0;

        foreach ($table['rows'] as $row) {
            $rowNo = (int) $row['row'];
            $get = function (string $field) use ($row, $fieldToCol) {
                if (!isset($fieldToCol[$field])) {
                    return null;
                }
                $v = $row['cells'][$fieldToCol[$field]] ?? null;
                if (is_string($v)) {
                    $v = trim(preg_replace('/\s+/u', ' ', $v) ?? $v);
                }
                return ($v === '' ) ? null : $v;
            };

            $number = $get('invoice_number');
            if ($number === null) {
                if ($current === null) {
                    if (!isset($fieldToCol['invoice_number'])) {
                        // No invoice number column at all: one row = one invoice.
                        $number = 'ROW-' . $rowNo;
                    } else {
                        continue;
                    }
                } else {
                    $number = $current->number;
                }
            }
            $number = is_float($number) ? Dec::parse($number) : (string) $number;

            if (!isset($invoices[$number])) {
                $inv = new Invoice();
                $inv->number = $number;
                $inv->sourceRow = $rowNo;
                $inv->sourceColumns = $sourceColumns;
                $invoices[$number] = $inv;
            }
            $inv = $invoices[$number];
            $current = $inv;

            $this->fillInvoiceFields($inv, $get, $rowNo, $sourceColumns);

            $hasLineData = false;
            foreach (['item_name', 'description', 'quantity', 'unit_price', 'line_net'] as $f) {
                if ($get($f) !== null) {
                    $hasLineData = true;
                }
            }
            if ($hasLineData) {
                $inv->lines[] = $this->buildLine($inv, $get, $rowNo, $sourceColumns);
            }
        }

        foreach ($invoices as $inv) {
            foreach ($inv->lines as $n => $line) {
                if ($line->id === '') {
                    $line->id = (string) ($n + 1);
                }
            }
        }
        return array_values($invoices);
    }

    private function fillInvoiceFields(Invoice $inv, callable $get, int $rowNo, array $cols): void
    {
        $setOnce = function (string $prop, ?string $value) use ($inv) {
            if ($value !== null && $value !== '' && $inv->$prop === '') {
                $inv->$prop = $value;
            }
        };
        $setOnceParty = function (string $prop, mixed $value) use ($inv) {
            if ($value !== null && (string) $value !== '' && $inv->buyer->$prop === '') {
                $inv->buyer->$prop = is_float($value) ? (string) Dec::parse($value) : (string) $value;
            }
        };

        if (($t = $get('invoice_type')) !== null && !isset($this->typeSet[spl_object_id($inv)])) {
            $inv->typeCode = $this->parseType((string) $t);
            $this->typeSet[spl_object_id($inv)] = true;
        }
        foreach (['issue_date' => 'issueDate', 'due_date' => 'dueDate', 'preceding_invoice_date' => 'precedingInvoiceDate'] as $f => $prop) {
            $v = $get($f);
            if ($v !== null && $inv->$prop === '') {
                $inv->$prop = $this->parseDate($inv, $f, $v, $rowNo, $cols);
            }
        }
        $setOnce('currency', $get('currency') !== null ? strtoupper((string) $get('currency')) : null);
        if (($v = $get('exchange_rate')) !== null && $inv->exchangeRate === '') {
            $inv->exchangeRate = $this->parseNumber($inv, 'exchange_rate', $v, $rowNo, $cols) ?? '';
        }
        foreach (['payment_means' => 'paymentMeansCode', 'buyer_reference' => 'buyerReference', 'purchase_order' => 'purchaseOrder',
                  'note' => 'note', 'transaction_flags' => 'transactionFlags', 'preceding_invoice' => 'precedingInvoiceNumber',
                  'credit_reason_code' => 'creditReasonCode', 'credit_reason_text' => 'creditReasonText'] as $f => $prop) {
            $v = $get($f);
            $setOnce($prop, $v === null ? null : (is_float($v) ? Dec::parse($v) : (string) $v));
        }
        if (($v = $get('invoice_total')) !== null && $inv->sourceTotal === '') {
            $inv->sourceTotal = $this->parseNumber($inv, 'invoice_total', $v, $rowNo, $cols) ?? '';
        }
        foreach (['free_zone', 'export'] as $flag) {
            $v = $get($flag);
            if ($v !== null && $this->yes((string) $v)) {
                $inv->setFlag($flag, true);
            }
        }
        foreach (['buyer_name' => 'name', 'buyer_trn' => 'trn', 'buyer_legal_id' => 'legalId', 'buyer_legal_id_type' => 'legalIdType',
                  'buyer_street' => 'street', 'buyer_city' => 'city', 'buyer_emirate' => 'emirate', 'buyer_country' => 'countryCode',
                  'buyer_endpoint' => 'endpointId', 'buyer_email' => 'email'] as $f => $prop) {
            $setOnceParty($prop, $get($f));
        }
    }

    private function buildLine(Invoice $inv, callable $get, int $rowNo, array $cols): InvoiceLine
    {
        $l = new InvoiceLine();
        $l->sourceRow = $rowNo;
        $str = fn ($v) => $v === null ? '' : (is_float($v) ? (string) Dec::parse($v) : (string) $v);
        $l->id = $str($get('line_id'));
        $l->itemName = $str($get('item_name'));
        $l->description = $str($get('description'));
        $l->unitCode = $str($get('unit'));
        $l->vatCategory = $str($get('vat_category'));
        $l->exemptionReasonCode = $str($get('exemption_code'));
        $l->exemptionReasonText = $str($get('exemption_text'));
        $l->itemType = $str($get('item_type'));
        $num = fn (string $f) => ($v = $get($f)) === null ? '' : ($this->parseNumber($inv, $f, $v, $rowNo, $cols) ?? '');
        $l->quantity = $num('quantity');
        $l->price = $num('unit_price');
        $l->allowance = $num('line_discount');
        $l->charge = $num('line_charge');
        $l->sourceNetAmount = $num('line_net');
        $l->sourceVatAmount = $num('vat_amount');
        $rate = $get('vat_rate');
        if ($rate !== null) {
            $parsed = $this->parseNumber($inv, 'vat_rate', $rate, $rowNo, $cols);
            // Excel percentage cells hold 0.05 for 5%.
            if ($parsed !== null && is_float($rate) && Dec::of($parsed)->isGreaterThan(0) && Dec::of($parsed)->isLessThan(1)) {
                $parsed = (string) Dec::of($parsed)->multipliedBy(100)->stripTrailingZeros();
            }
            $l->vatRate = $parsed ?? '';
        }
        return $l;
    }

    private function parseType(string $t): string
    {
        $n = mb_strtolower(trim($t));
        if (in_array($n, ['381', 'cn', 'credit note', 'credit', 'creditnote', 'credit memo', 'sales return', 'إشعار دائن'], true) || str_contains($n, 'credit')) {
            return Codes::TYPE_CREDIT_NOTE;
        }
        if ($n === '480' || str_contains($n, 'commercial') || str_contains($n, 'out of scope')) {
            return Codes::TYPE_OUT_OF_SCOPE;
        }
        return Codes::TYPE_TAX_INVOICE;
    }

    private function yes(string $v): bool
    {
        return in_array(mb_strtolower(trim($v)), ['1', 'y', 'yes', 'true', 'x', 'نعم'], true);
    }

    private function parseNumber(Invoice $inv, string $field, mixed $v, int $rowNo, array $cols): ?string
    {
        $p = Dec::parse($v);
        if ($p === null) {
            $inv->importIssues[] = ['field' => $field, 'row' => $rowNo, 'column' => $cols[$field] ?? $field, 'value' => (string) $v, 'problem' => 'not_a_number'];
        }
        return $p;
    }

    /** Reads ISO, day-first (UAE habit), "5 Jan 2027" and Excel serial dates. Returns Y-m-d or the raw text if unreadable. */
    private function parseDate(Invoice $inv, string $field, mixed $v, int $rowNo, array $cols): string
    {
        if (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^\d{5}(\.\d+)?$/', $v))) {
            $serial = (float) $v;
            if ($serial > 20000 && $serial < 80000) {
                return ExcelDate::excelToDateTimeObject($serial)->format('Y-m-d');
            }
        }
        $s = trim((string) $v);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
        }
        if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})$#', $s, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if ($y < 100) {
                $y += 2000;
            }
            if ($mo > 12 && $d <= 12) { // clearly month-first
                [$d, $mo] = [$mo, $d];
            } elseif ($d <= 12 && $mo <= 12 && $d !== $mo) {
                $inv->importIssues[] = ['field' => $field, 'row' => $rowNo, 'column' => $cols[$field] ?? $field, 'value' => $s,
                    'problem' => 'ambiguous_date', 'read_as' => sprintf('%04d-%02d-%02d', $y, $mo, $d)];
            }
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }
        foreach (['j M Y', 'd M Y', 'j F Y', 'd-M-Y', 'd-M-y', 'M j, Y', 'F j, Y', 'j-M-y'] as $fmt) {
            $dt = DateTimeImmutable::createFromFormat('!' . $fmt, $s);
            if ($dt !== false && $dt->format($fmt) === $s) {
                return $dt->format('Y-m-d');
            }
        }
        $inv->importIssues[] = ['field' => $field, 'row' => $rowNo, 'column' => $cols[$field] ?? $field, 'value' => $s, 'problem' => 'not_a_date'];
        return $s;
    }
}
