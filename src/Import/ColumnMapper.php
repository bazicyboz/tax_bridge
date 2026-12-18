<?php

declare(strict_types=1);

namespace TaxBridge\Import;

use TaxBridge\Domain\Codes;

/**
 * Suggests which spreadsheet column holds which field, from the column's name
 * and its sample values. Presets cover common export layouts.
 * A mapping is array<int columnIndex, string fieldKey>.
 */
final class ColumnMapper
{
    /**
     * Export layouts of common tools. ASSUMPTION: column names are taken from typical
     * exports and must be checked against real files from pilot customers.
     */
    public const PRESETS = [
        'zoho_books' => [
            'label' => 'Zoho Books invoice export',
            'columns' => [
                'Invoice Number' => 'invoice_number', 'Invoice Date' => 'issue_date', 'Due Date' => 'due_date',
                'Customer Name' => 'buyer_name', 'Currency Code' => 'currency', 'Exchange Rate' => 'exchange_rate',
                'Item Name' => 'item_name', 'Item Desc' => 'description', 'Quantity' => 'quantity', 'Usage unit' => 'unit',
                'Item Price' => 'unit_price', 'Discount Amount' => 'line_discount', 'Item Tax %' => 'vat_rate', 'Item Tax Amount' => 'vat_amount',
                'Item Total' => 'line_net', 'Total' => 'invoice_total', 'Tax Registration Number' => 'buyer_trn',
                'Billing Address' => 'buyer_street', 'Billing City' => 'buyer_city', 'Billing State' => 'buyer_emirate',
                'Billing Country' => 'buyer_country', 'PurchaseOrder' => 'purchase_order', 'Notes' => 'note',
            ],
        ],
        'xero' => [
            'label' => 'Xero sales invoice export',
            'columns' => [
                '*ContactName' => 'buyer_name', 'EmailAddress' => 'buyer_email', 'POAddressLine1' => 'buyer_street',
                'POCity' => 'buyer_city', 'PORegion' => 'buyer_emirate', 'POCountry' => 'buyer_country',
                '*InvoiceNumber' => 'invoice_number', 'Reference' => 'buyer_reference', '*InvoiceDate' => 'issue_date',
                '*DueDate' => 'due_date', 'Total' => 'invoice_total', 'InventoryItemCode' => 'item_name', '*Description' => 'description',
                '*Quantity' => 'quantity', '*UnitAmount' => 'unit_price', 'Discount' => 'line_discount', 'LineAmount' => 'line_net',
                '*TaxType' => 'vat_category', 'TaxAmount' => 'vat_amount', 'Currency' => 'currency',
            ],
        ],
        'tallyprime' => [
            'label' => 'TallyPrime sales register export',
            'columns' => [
                'Voucher No.' => 'invoice_number', 'Date' => 'issue_date', 'Party Name' => 'buyer_name', 'TRN' => 'buyer_trn',
                'Stock Item' => 'item_name', 'Quantity' => 'quantity', 'Rate' => 'unit_price', 'Amount' => 'line_net',
                'VAT %' => 'vat_rate', 'VAT Amount' => 'vat_amount', 'Emirate' => 'buyer_emirate', 'Voucher Type' => 'invoice_type',
            ],
        ],
    ];

    /**
     * @param string[] $headers
     * @param array<int, array{row:int, cells:array}> $rows
     * @return array<int, string>
     */
    public function suggest(array $headers, array $rows, ?string $preset = null): array
    {
        $map = [];
        $used = [];
        $normHeaders = array_map([FieldCatalog::class, 'normalise'], $headers);

        if ($preset !== null && isset(self::PRESETS[$preset])) {
            $presetCols = [];
            foreach (self::PRESETS[$preset]['columns'] as $col => $field) {
                $presetCols[FieldCatalog::normalise($col)] = $field;
            }
            foreach ($normHeaders as $i => $h) {
                if (isset($presetCols[$h]) && !isset($used[$presetCols[$h]])) {
                    $map[$i] = $presetCols[$h];
                    $used[$presetCols[$h]] = true;
                }
            }
        }

        // 1. Exact synonym match.
        foreach ($normHeaders as $i => $h) {
            if (isset($map[$i])) {
                continue;
            }
            foreach (FieldCatalog::FIELDS as $key => [, , $syns]) {
                if (isset($used[$key])) {
                    continue;
                }
                if (in_array($h, array_map([FieldCatalog::class, 'normalise'], $syns), true)) {
                    $map[$i] = $key;
                    $used[$key] = true;
                    break;
                }
            }
        }

        // 2. Sample values for columns still unmapped.
        foreach ($normHeaders as $i => $h) {
            if (isset($map[$i])) {
                continue;
            }
            $samples = $this->samples($rows, $i);
            $guess = $this->guessFromValues($samples);
            if ($guess !== null && !isset($used[$guess])) {
                $map[$i] = $guess;
                $used[$guess] = true;
            }
        }

        // 3. Header contains a synonym (e.g. "Customer TRN No.").
        foreach ($normHeaders as $i => $h) {
            if (isset($map[$i]) || mb_strlen($h) < 3) {
                continue;
            }
            foreach (FieldCatalog::FIELDS as $key => [, , $syns]) {
                if (isset($used[$key])) {
                    continue;
                }
                foreach ($syns as $syn) {
                    $syn = FieldCatalog::normalise($syn);
                    if (mb_strlen($syn) >= 4 && str_contains($h, $syn)) {
                        $map[$i] = $key;
                        $used[$key] = true;
                        continue 3;
                    }
                }
            }
        }

        ksort($map);
        return $map;
    }

    public function detectPreset(array $headers): ?string
    {
        $norm = array_map([FieldCatalog::class, 'normalise'], $headers);
        $best = null;
        $bestScore = 0;
        foreach (self::PRESETS as $key => $preset) {
            $cols = array_map([FieldCatalog::class, 'normalise'], array_keys($preset['columns']));
            $score = count(array_intersect($cols, $norm)) / max(1, count($cols));
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $key;
            }
        }
        return $bestScore >= 0.6 ? $best : null;
    }

    public function samples(array $rows, int $col, int $n = 5): array
    {
        $out = [];
        foreach ($rows as $r) {
            $v = $r['cells'][$col] ?? null;
            if ($v !== null && trim((string) $v) !== '') {
                $out[] = (string) $v;
                if (count($out) >= $n) {
                    break;
                }
            }
        }
        return $out;
    }

    private function guessFromValues(array $samples): ?string
    {
        if ($samples === []) {
            return null;
        }
        $all = fn (callable $f) => count(array_filter($samples, $f)) === count($samples);
        if ($all(fn ($v) => preg_match('/^1\d{12}03$/', preg_replace('/\D/', '', $v) ?? '') === 1)) {
            return 'buyer_trn';
        }
        if ($all(fn ($v) => isset(Codes::EMIRATES[strtoupper(trim($v))]) || isset(Codes::EMIRATE_ALIASES[mb_strtolower(trim($v))]))) {
            return 'buyer_emirate';
        }
        if ($all(fn ($v) => preg_match('/^[A-Z]{3}$/', trim($v)) === 1 && in_array(trim($v), ['AED', 'USD', 'EUR', 'GBP', 'SAR', 'INR', 'OMR', 'QAR', 'KWD', 'BHD'], true))) {
            return 'currency';
        }
        return null;
    }
}
