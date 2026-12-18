<?php

declare(strict_types=1);

namespace TaxBridge\Import;

/**
 * The fields a spreadsheet column can be mapped to.
 * Seller fields are not here on purpose: they come from the company profile.
 */
final class FieldCatalog
{
    /** key => [label, level, synonyms] (synonyms are compared after normalise()). */
    public const FIELDS = [
        // Invoice level
        'invoice_number' => ['Invoice number', 'invoice', ['invoice number', 'invoice no', 'invoice #', 'inv no', 'invoice id', 'invoicenumber', 'bill number', 'bill no', 'voucher no', 'voucher number', 'document number', 'doc no', 'رقم الفاتورة']],
        'invoice_type' => ['Document type (invoice / credit note)', 'invoice', ['type', 'document type', 'invoice type', 'doc type', 'transaction type', 'voucher type']],
        'issue_date' => ['Invoice date', 'invoice', ['invoice date', 'date', 'issue date', 'bill date', 'voucher date', 'document date', 'invoicedate', 'تاريخ الفاتورة']],
        'due_date' => ['Payment due date', 'invoice', ['due date', 'payment due date', 'due on', 'duedate']],
        'currency' => ['Currency', 'invoice', ['currency', 'currency code', 'curr', 'ccy', 'العملة']],
        'exchange_rate' => ['Exchange rate to AED', 'invoice', ['exchange rate', 'fx rate', 'rate to aed', 'conversion rate']],
        'payment_means' => ['Payment means code', 'invoice', ['payment means', 'payment method', 'payment mode', 'payment means code']],
        'buyer_reference' => ['Buyer reference', 'invoice', ['reference', 'buyer reference', 'customer reference', 'your reference', 'ref']],
        'purchase_order' => ['Purchase order', 'invoice', ['po', 'po number', 'purchase order', 'po no', 'order number', 'lpo', 'lpo no']],
        'note' => ['Invoice note', 'invoice', ['notes', 'note', 'remarks', 'terms', 'narration']],
        'transaction_flags' => ['Transaction type flags (8 digits)', 'invoice', ['transaction flags', 'transaction type code', 'trans type flags']],
        'free_zone' => ['Free Zone supply (yes/no)', 'invoice', ['free zone', 'freezone', 'designated zone']],
        'export' => ['Export (yes/no)', 'invoice', ['export', 'is export']],
        'preceding_invoice' => ['Original invoice number (credit notes)', 'invoice', ['original invoice', 'original invoice number', 'reference invoice', 'against invoice', 'applied to invoice', 'credited invoice']],
        'preceding_invoice_date' => ['Original invoice date (credit notes)', 'invoice', ['original invoice date', 'reference invoice date']],
        'credit_reason_code' => ['Credit note reason code', 'invoice', ['reason code', 'credit reason code', 'credit note reason code']],
        'credit_reason_text' => ['Credit note reason', 'invoice', ['reason', 'credit reason', 'credit note reason']],
        'invoice_total' => ['Invoice total in the file (checked, not used)', 'invoice', ['total', 'invoice total', 'grand total', 'total amount', 'amount due', 'net payable', 'total incl vat', 'total including vat']],
        // Buyer
        'buyer_name' => ['Buyer name', 'invoice', ['customer', 'customer name', 'buyer', 'buyer name', 'client', 'client name', 'party name', 'party', 'contactname', 'bill to', 'اسم العميل']],
        'buyer_trn' => ['Buyer TRN', 'invoice', ['customer trn', 'buyer trn', 'trn', 'tax registration number', 'customer tax id', 'vat number', 'vat no', 'party trn', 'tax number', 'customer vat number', 'رقم التسجيل الضريبي']],
        'buyer_legal_id' => ['Buyer trade licence / legal ID', 'invoice', ['trade licence', 'trade license', 'licence no', 'license number', 'customer trade licence', 'cr number']],
        'buyer_legal_id_type' => ['Buyer legal ID type (TL, EID, PAS, CD)', 'invoice', ['legal id type', 'licence type', 'id type']],
        'buyer_street' => ['Buyer address line 1', 'invoice', ['address', 'address line 1', 'billing address', 'customer address', 'street', 'poaddressline1', 'billing street', 'address 1']],
        'buyer_city' => ['Buyer city', 'invoice', ['city', 'billing city', 'customer city', 'pocity', 'town']],
        'buyer_emirate' => ['Buyer emirate', 'invoice', ['emirate', 'state', 'billing state', 'region', 'poregion', 'place of supply', 'customer emirate', 'الإمارة']],
        'buyer_country' => ['Buyer country', 'invoice', ['country', 'billing country', 'customer country', 'pocountry', 'country code']],
        'buyer_endpoint' => ['Buyer Peppol endpoint', 'invoice', ['peppol id', 'peppol endpoint', 'endpoint id', 'buyer endpoint', 'electronic address']],
        'buyer_email' => ['Buyer email', 'invoice', ['email', 'customer email', 'emailaddress', 'email address']],
        // Line level
        'line_id' => ['Line number', 'line', ['line', 'line no', 'line number', 'line id', 'sr no', 's no', 'sl no', 'item no']],
        'item_name' => ['Item name', 'line', ['item', 'item name', 'product', 'product name', 'service', 'stock item', 'item code', 'inventoryitemcode', 'name of item', 'particulars']],
        'description' => ['Item description', 'line', ['description', 'item description', 'item desc', 'details', 'line description', 'الوصف']],
        'quantity' => ['Quantity', 'line', ['quantity', 'qty', 'units', 'no of units', 'الكمية']],
        'unit' => ['Unit of measure', 'line', ['unit', 'uom', 'unit of measure', 'usage unit', 'unit code']],
        'unit_price' => ['Unit price (excl. VAT)', 'line', ['unit price', 'price', 'rate', 'unitamount', 'item price', 'unit rate', 'سعر الوحدة']],
        'line_discount' => ['Line discount amount', 'line', ['discount', 'discount amount', 'line discount']],
        'line_charge' => ['Line charge amount', 'line', ['charge', 'line charge', 'additional charge']],
        'line_net' => ['Line amount excl. VAT (checked)', 'line', ['amount', 'line amount', 'lineamount', 'net amount', 'taxable amount', 'item total', 'line total', 'amount excl vat', 'subtotal']],
        'vat_category' => ['VAT category', 'line', ['vat category', 'tax category', 'taxtype', 'tax type', 'vat type', 'vat treatment', 'tax treatment']],
        'vat_rate' => ['VAT rate %', 'line', ['vat', 'vat %', 'vat rate', 'tax %', 'tax rate', 'item tax %', 'vat percent', 'نسبة الضريبة']],
        'vat_amount' => ['VAT amount (checked)', 'line', ['vat amount', 'tax amount', 'taxamount', 'item tax', 'item tax amount', 'line vat']],
        'exemption_code' => ['VAT exemption reason code', 'line', ['exemption code', 'exemption reason code', 'vatex']],
        'exemption_text' => ['VAT exemption reason', 'line', ['exemption reason', 'exemption', 'reason for exemption']],
        'item_type' => ['Item type (goods / services)', 'line', ['item type', 'goods or services', 'goods/services']],
    ];

    public static function label(string $key): string
    {
        return self::FIELDS[$key][0] ?? $key;
    }

    public static function normalise(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = str_replace(['*', '_', '-', '.', '/', '(', ')', ':'], ' ', $s);
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        return trim($s);
    }
}
