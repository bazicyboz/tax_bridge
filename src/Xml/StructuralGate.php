<?php

declare(strict_types=1);

namespace TaxBridge\Xml;

use DOMDocument;
use DOMXPath;
use TaxBridge\Support\Dec;
use TaxBridge\Validation\Finding;

/**
 * Stand-in for the official schematron: checks the XML parses, that every
 * mandatory element is present and that totals in the XML add up.
 * It does NOT replace the official PINT AE schematron (see README, "Final gate").
 */
final class StructuralGate implements XmlGate
{
    public function name(): string
    {
        return 'tax-bridge structural check (official PINT AE schematron not wired in yet)';
    }

    public function check(string $xml): array
    {
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($xml);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$ok) {
            $msg = $errors ? trim($errors[0]->message) : 'unknown error';
            return [$this->f('XML-000', "The generated XML is not well formed: $msg")];
        }
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('cac', UblWriter::NS_CAC);
        $xp->registerNamespace('cbc', UblWriter::NS_CBC);
        $credit = $doc->documentElement->localName === 'CreditNote';
        $lineEl = $credit ? 'cac:CreditNoteLine' : 'cac:InvoiceLine';
        $qtyEl = $credit ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity';

        $required = [
            'cbc:CustomizationID', 'cbc:ProfileID', 'cbc:ProfileExecutionID', 'cbc:ID', 'cbc:UUID', 'cbc:IssueDate',
            $credit ? 'cbc:CreditNoteTypeCode' : 'cbc:InvoiceTypeCode', 'cbc:DocumentCurrencyCode',
            'cac:AccountingSupplierParty/cac:Party/cbc:EndpointID[@schemeID]',
            'cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName',
            'cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:CompanyID[@schemeAgencyID]',
            'cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID',
            'cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:StreetName',
            'cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:CityName',
            'cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:CountrySubentity',
            'cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode',
            'cac:AccountingCustomerParty/cac:Party/cbc:EndpointID[@schemeID]',
            'cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName',
            'cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:StreetName',
            'cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:CityName',
            'cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode',
            'cac:PaymentMeans/cbc:PaymentMeansCode',
            'cac:TaxTotal/cbc:TaxAmount', 'cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:ID',
            'cac:LegalMonetaryTotal/cbc:LineExtensionAmount', 'cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount',
            'cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount', 'cac:LegalMonetaryTotal/cbc:PayableAmount',
            $lineEl,
        ];
        $out = [];
        foreach ($required as $path) {
            if ($xp->query('/*/' . $path)->length === 0) {
                $out[] = $this->f('XML-001', "The generated XML is missing $path.");
            }
        }
        foreach ($xp->query('/*/' . $lineEl) as $i => $line) {
            foreach ([$qtyEl . '[@unitCode]', 'cbc:LineExtensionAmount', 'cac:Item/cbc:Name', 'cac:Item/cbc:Description',
                      'cac:Item/cac:ClassifiedTaxCategory/cbc:ID', 'cac:Price/cbc:PriceAmount', 'cac:Price/cbc:BaseQuantity',
                      'cac:Price/cac:AllowanceCharge/cbc:BaseAmount', 'cac:ItemPriceExtension/cbc:Amount',
                      'cac:ItemPriceExtension/cac:TaxTotal/cbc:TaxAmount'] as $p) {
                if ($xp->query($p, $line)->length === 0) {
                    $out[] = $this->f('XML-002', 'Line ' . ($i + 1) . " is missing $p.");
                }
            }
        }
        // Totals add up (ALIGNED-IBRP-S-08 style cross-checks on the XML itself).
        $sumLines = '0';
        foreach ($xp->query('/*/' . $lineEl . '/cbc:LineExtensionAmount') as $n) {
            $sumLines = (string) Dec::of($sumLines)->plus(Dec::of($n->textContent));
        }
        $lea = $xp->evaluate('string(/*/cac:LegalMonetaryTotal/cbc:LineExtensionAmount)');
        if ($lea !== '' && !Dec::eq($lea, $sumLines)) {
            $out[] = $this->f('XML-003', "Sum of line amounts ($sumLines) does not equal LineExtensionAmount ($lea).");
        }
        $sumTax = '0';
        foreach ($xp->query('/*/cac:TaxTotal[1]/cac:TaxSubtotal/cbc:TaxAmount') as $n) {
            $sumTax = (string) Dec::of($sumTax)->plus(Dec::of($n->textContent));
        }
        $tax = $xp->evaluate('string(/*/cac:TaxTotal[1]/cbc:TaxAmount)');
        if ($tax !== '' && !Dec::eq($tax, $sumTax)) {
            $out[] = $this->f('XML-004', "VAT breakdown ($sumTax) does not equal the tax total ($tax).");
        }
        $excl = $xp->evaluate('string(/*/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount)');
        $incl = $xp->evaluate('string(/*/cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount)');
        if ($excl !== '' && $incl !== '' && !Dec::of($excl)->plus(Dec::of($tax ?: '0'))->isEqualTo(Dec::of($incl))) {
            $out[] = $this->f('XML-005', "Total without VAT plus VAT does not equal the total with VAT.");
        }
        $payable = $xp->evaluate('string(/*/cac:LegalMonetaryTotal/cbc:PayableAmount)');
        $prepaid = $xp->evaluate('string(/*/cac:LegalMonetaryTotal/cbc:PrepaidAmount)') ?: '0';
        $rounding = $xp->evaluate('string(/*/cac:LegalMonetaryTotal/cbc:PayableRoundingAmount)') ?: '0';
        if ($incl !== '' && $payable !== '' && !Dec::of($incl)->minus(Dec::of($prepaid))->plus(Dec::of($rounding))->isEqualTo(Dec::of($payable))) {
            $out[] = $this->f('XML-006', 'Amount due does not equal the total with VAT less amounts already paid.');
        }
        return $out;
    }

    private function f(string $id, string $msg): Finding
    {
        return new Finding($id, Finding::ERROR, 'xml', $msg, 'خطأ في ملف XML: ' . $msg, 'This is a tax-bridge bug, not a problem with your data. Please report it.', '', '', 0, '', $id, 'Generated XML failed the final check');
    }
}
