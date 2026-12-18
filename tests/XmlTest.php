<?php

declare(strict_types=1);

namespace TaxBridge\Tests;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use TaxBridge\Xml\StructuralGate;
use TaxBridge\Xml\UblWriter;

final class XmlTest extends TestCase
{
    use Pipeline;

    private function xpath(string $xml): DOMXPath
    {
        $doc = new DOMDocument();
        $this->assertTrue($doc->loadXML($xml));
        $x = new DOMXPath($doc);
        $x->registerNamespace('cbc', UblWriter::NS_CBC);
        $x->registerNamespace('cac', UblWriter::NS_CAC);
        return $x;
    }

    public function testInvoiceCarriesPintAeHeaderAndUaeExtensions(): void
    {
        $inv = self::runFile('invoices-valid.csv')['INV-2026-0101']['invoice'];
        $xml = (new UblWriter())->write($inv);
        $x = $this->xpath($xml);
        $this->assertSame('urn:peppol:pint:billing-1@ae-1', $x->evaluate('string(/*/cbc:CustomizationID)'));
        $this->assertSame('00000000', $x->evaluate('string(/*/cbc:ProfileExecutionID)'));
        $this->assertSame('380', $x->evaluate('string(/*/cbc:InvoiceTypeCode)'));
        $this->assertSame('0235', $x->evaluate('string(//cac:AccountingSupplierParty//cbc:EndpointID/@schemeID)'));
        $this->assertSame('DXB', $x->evaluate('string(//cac:AccountingCustomerParty//cbc:CountrySubentity)'));
        $this->assertSame('6037.50', $x->evaluate('string(//cac:LegalMonetaryTotal/cbc:PayableAmount)'));
        $this->assertSame(2.0, $x->evaluate('count(//cac:InvoiceLine/cac:ItemPriceExtension/cbc:Amount)'));
        $this->assertSame('50.00', $x->evaluate('string(//cac:InvoiceLine[cbc:ID="2"]/cac:AllowanceCharge/cbc:Amount)'));
        $this->assertSame([], (new StructuralGate())->check($xml));
    }

    public function testForeignCurrencyAddsAedTotals(): void
    {
        $inv = self::runFile('invoices-valid.csv')['INV-2026-0103']['invoice'];
        $x = $this->xpath((new UblWriter())->write($inv));
        $this->assertSame('AED', $x->evaluate('string(/*/cbc:TaxCurrencyCode)'));
        $this->assertSame(2.0, $x->evaluate('count(/*/cac:TaxTotal)'));
        $this->assertSame('275.44', $x->evaluate('string(/*/cac:TaxTotal[2]/cbc:TaxAmount)'));
        $this->assertSame('5784.19', $x->evaluate('string(//cac:AdditionalDocumentReference[cbc:DocumentTypeCode="aedtotal-incl-vat"]/cbc:DocumentDescription)'));
    }

    public function testExemptLineHasReasonAndNoPercent(): void
    {
        $inv = self::runFile('invoices-valid.csv')['INV-2026-0102']['invoice'];
        $x = $this->xpath((new UblWriter())->write($inv));
        $this->assertSame(0.0, $x->evaluate('count(//cac:TaxSubtotal/cac:TaxCategory[cbc:ID="E"]/cbc:Percent)'));
        $this->assertSame('VATEX-AE-RESIDENTIAL', $x->evaluate('string(//cac:TaxSubtotal/cac:TaxCategory[cbc:ID="E"]/cbc:TaxExemptionReasonCode)'));
    }

    public function testCreditNote(): void
    {
        $inv = self::runFile('invoices-valid.csv')['CN-2026-0007']['invoice'];
        $xml = (new UblWriter())->write($inv);
        $x = $this->xpath($xml);
        $this->assertSame('CreditNote', $x->document->documentElement->localName);
        $this->assertSame('381', $x->evaluate('string(/*/cbc:CreditNoteTypeCode)'));
        $this->assertSame('INV-2026-0101', $x->evaluate('string(//cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID)'));
        $this->assertSame('VD', $x->evaluate('string(//cac:DiscrepancyResponse/cbc:ResponseCode)'));
        $this->assertSame(1.0, $x->evaluate('count(//cac:CreditNoteLine/cbc:CreditedQuantity)'));
        $this->assertSame([], (new StructuralGate())->check($xml));
    }

    public function testFinalCheckCatchesBrokenXml(): void
    {
        $gate = new StructuralGate();
        $xml = (new UblWriter())->write(self::invoice());
        $tampered = preg_replace('#<cbc:PayableAmount currencyID="AED">[^<]+#', '<cbc:PayableAmount currencyID="AED">1.00', $xml);
        $this->assertNotEmpty($gate->check($tampered));
        $this->assertNotEmpty($gate->check('<Invoice'));
        $noUuid = preg_replace('#<cbc:UUID>[^<]+</cbc:UUID>#', '', $xml);
        $this->assertNotEmpty($gate->check($noUuid));
    }
}
