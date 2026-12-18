<?php

declare(strict_types=1);

namespace TaxBridge\Domain;

/** One invoice line (IBG-25). Amounts are decimal strings. */
final class InvoiceLine
{
    public string $id = '';
    public string $itemName = '';
    public string $description = '';
    public string $quantity = '';
    public string $unitCode = '';
    /** Net unit price, IBT-146. */
    public string $price = '';
    /** Gross unit price, IBT-148, and price discount IBT-147 (gross - discount = net). */
    public string $grossPrice = '';
    public string $priceDiscount = '';
    public string $baseQuantity = '1';
    public string $allowance = '';
    public string $charge = '';
    public string $vatCategory = '';
    public string $vatRate = '';
    public string $exemptionReasonCode = '';
    public string $exemptionReasonText = '';
    /** Item type BTAE-13: G goods, S services, B both. Optional in v1. */
    public string $itemType = '';

    // Calculated by the enricher (never trusted from the file).
    public string $netAmount = '';
    public string $vatAmount = '';
    public string $netAmountAed = '';
    public string $vatAmountAed = '';

    // What the source file said, kept to compare (IBR-147-AE and warnings).
    public string $sourceNetAmount = '';
    public string $sourceVatAmount = '';

    /** Spreadsheet row number this line came from (1-based, as the user sees it). */
    public int $sourceRow = 0;

    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public static function fromArray(array $a): self
    {
        $l = new self();
        foreach ($a as $k => $v) {
            if (property_exists($l, $k)) {
                $l->$k = $k === 'sourceRow' ? (int) $v : (string) ($v ?? '');
            }
        }
        return $l;
    }
}
