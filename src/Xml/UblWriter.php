<?php

declare(strict_types=1);

namespace TaxBridge\Xml;

use DOMDocument;
use DOMElement;
use TaxBridge\Domain\Codes;
use TaxBridge\Domain\Invoice;
use TaxBridge\Domain\InvoiceLine;
use TaxBridge\Domain\Party;
use TaxBridge\Support\Dec;

/**
 * Writes the canonical invoice as UBL 2.1 XML following PINT AE v1.0.4:
 * an Invoice for tax invoices and commercial invoices, a CreditNote for credit notes.
 *
 * Element order follows the PINT AE syntax binding on docs.peppol.eu. Points marked
 * ASSUMPTION in comments could not be confirmed there and must be checked with the
 * official schematron or the partner ASP's validator before go-live.
 */
final class UblWriter
{
    public const NS_INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
    public const NS_CREDIT = 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2';
    public const NS_CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
    public const NS_CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    private DOMDocument $doc;
    private string $cur = 'AED';

    public function write(Invoice $inv): string
    {
        $credit = $inv->isCreditNote();
        $this->doc = new DOMDocument('1.0', 'UTF-8');
        $this->doc->formatOutput = true;
        $this->cur = $inv->currency ?: 'AED';
        $foreign = $this->cur !== 'AED';

        $root = $this->doc->createElementNS($credit ? self::NS_CREDIT : self::NS_INVOICE, $credit ? 'CreditNote' : 'Invoice');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cac', self::NS_CAC);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cbc', self::NS_CBC);
        $this->doc->appendChild($root);

        $this->cbc($root, 'CustomizationID', $inv->customizationId ?: Codes::CUSTOMIZATION_ID);
        $this->cbc($root, 'ProfileID', $inv->profileId ?: Codes::PROFILE_ID);
        $this->cbc($root, 'ProfileExecutionID', $inv->transactionFlags ?: '00000000');
        $this->cbc($root, 'ID', $inv->number);
        $this->cbc($root, 'UUID', $inv->uuid);
        $this->cbc($root, 'IssueDate', $inv->issueDate);
        if (!$credit && $inv->dueDate !== '') {
            $this->cbc($root, 'DueDate', $inv->dueDate);
        }
        $this->cbc($root, $credit ? 'CreditNoteTypeCode' : 'InvoiceTypeCode', $inv->typeCode);
        if ($inv->note !== '') {
            $this->cbc($root, 'Note', $inv->note);
        }
        $this->cbc($root, 'DocumentCurrencyCode', $this->cur);
        if ($foreign) {
            $this->cbc($root, 'TaxCurrencyCode', 'AED');
        }
        if ($inv->buyerReference !== '') {
            $this->cbc($root, 'BuyerReference', $inv->buyerReference);
        }
        if ($credit && ($inv->creditReasonCode !== '' || $inv->creditReasonText !== '')) {
            // ASSUMPTION: credit note reason (IBR-158-AE) carried in DiscrepancyResponse.
            $dr = $this->cac($root, 'DiscrepancyResponse');
            if ($inv->creditReasonCode !== '') {
                $this->cbc($dr, 'ResponseCode', strtoupper($inv->creditReasonCode));
            }
            if ($inv->creditReasonText !== '') {
                $this->cbc($dr, 'Description', $inv->creditReasonText);
            }
        }
        if ($inv->purchaseOrder !== '') {
            $this->cbc($this->cac($root, 'OrderReference'), 'ID', $inv->purchaseOrder);
        }
        if ($inv->precedingInvoiceNumber !== '') {
            $ref = $this->cac($this->cac($root, 'BillingReference'), 'InvoiceDocumentReference');
            $this->cbc($ref, 'ID', $inv->precedingInvoiceNumber);
            if ($inv->precedingInvoiceDate !== '') {
                $this->cbc($ref, 'IssueDate', $inv->precedingInvoiceDate);
            }
        }
        if ($foreign) {
            // BTAE-20: total with VAT in AED.
            $adr = $this->cac($root, 'AdditionalDocumentReference');
            $this->cbc($adr, 'ID', 'AED');
            $this->cbc($adr, 'DocumentTypeCode', 'aedtotal-incl-vat');
            $this->cbc($adr, 'DocumentDescription', Dec::money($inv->taxInclusiveAed));
        }

        $this->party($this->cac($root, 'AccountingSupplierParty'), $inv->seller);
        $this->party($this->cac($root, 'AccountingCustomerParty'), $inv->buyer);

        $pm = $this->cac($root, 'PaymentMeans');
        $this->cbc($pm, 'PaymentMeansCode', $inv->paymentMeansCode ?: '30');
        if ($credit && $inv->dueDate !== '') {
            $this->cbc($pm, 'PaymentDueDate', $inv->dueDate);
        }

        if ($foreign && $inv->exchangeRate !== '') {
            // ASSUMPTION: BTAE-04 exchange rate carried in the standard UBL TaxExchangeRate.
            $x = $this->cac($root, 'TaxExchangeRate');
            $this->cbc($x, 'SourceCurrencyCode', $this->cur);
            $this->cbc($x, 'TargetCurrencyCode', 'AED');
            $this->cbc($x, 'CalculationRate', $inv->exchangeRate);
            $this->cbc($x, 'MathematicOperatorCode', 'Multiply');
        }

        $tt = $this->cac($root, 'TaxTotal');
        $this->amount($tt, 'TaxAmount', $inv->taxTotal);
        foreach ($inv->vatBreakdown as $g) {
            $st = $this->cac($tt, 'TaxSubtotal');
            $this->amount($st, 'TaxableAmount', $g['taxable']);
            $this->amount($st, 'TaxAmount', $g['tax']);
            $this->taxCategory($st, 'TaxCategory', $g['category'], $g['rate'], $g['exemptionReasonCode'] ?? '', $g['exemptionReasonText'] ?? '');
        }
        if ($foreign) {
            $this->amount($this->cac($root, 'TaxTotal'), 'TaxAmount', $inv->taxTotalAed, 'AED');
        }

        $lmt = $this->cac($root, 'LegalMonetaryTotal');
        $this->amount($lmt, 'LineExtensionAmount', $inv->lineTotal);
        $this->amount($lmt, 'TaxExclusiveAmount', $inv->taxExclusive);
        $this->amount($lmt, 'TaxInclusiveAmount', $inv->taxInclusive);
        $this->amount($lmt, 'PayableAmount', $inv->payable);

        foreach ($inv->lines as $l) {
            $this->line($root, $l, $credit);
        }

        return $this->doc->saveXML();
    }

    private function party(DOMElement $wrapper, Party $p): void
    {
        $party = $this->cac($wrapper, 'Party');
        $ep = $this->cbc($party, 'EndpointID', $p->endpointId);
        $ep->setAttribute('schemeID', $p->endpointScheme ?: Codes::SCHEME_UAE);
        if ($p->name !== '') {
            $this->cbc($this->cac($party, 'PartyName'), 'Name', $p->name);
        }
        $addr = $this->cac($party, 'PostalAddress');
        $this->cbc($addr, 'StreetName', $p->street);
        if ($p->street2 !== '') {
            $this->cbc($addr, 'AdditionalStreetName', $p->street2);
        }
        $this->cbc($addr, 'CityName', $p->city);
        if ($p->postalZone !== '') {
            $this->cbc($addr, 'PostalZone', $p->postalZone);
        }
        if ($p->emirate !== '') {
            $this->cbc($addr, 'CountrySubentity', $p->emirate);
        }
        $this->cbc($this->cac($addr, 'Country'), 'IdentificationCode', $p->countryCode);
        if ($p->trn !== '') {
            $pts = $this->cac($party, 'PartyTaxScheme');
            $this->cbc($pts, 'CompanyID', $p->trn);
            $this->cbc($this->cac($pts, 'TaxScheme'), 'ID', 'VAT');
        }
        $ple = $this->cac($party, 'PartyLegalEntity');
        $this->cbc($ple, 'RegistrationName', $p->name);
        if ($p->legalId !== '') {
            $cid = $this->cbc($ple, 'CompanyID', $p->legalId);
            if ($p->legalIdType !== '') {
                $cid->setAttribute('schemeAgencyID', $p->legalIdType);
            }
            if ($p->legalIdAuthority !== '') {
                $cid->setAttribute('schemeAgencyName', $p->legalIdAuthority);
            }
        }
        if ($p->email !== '') {
            $this->cbc($this->cac($party, 'Contact'), 'ElectronicMail', $p->email);
        }
    }

    private function line(DOMElement $root, InvoiceLine $l, bool $credit): void
    {
        $el = $this->cac($root, $credit ? 'CreditNoteLine' : 'InvoiceLine');
        $this->cbc($el, 'ID', $l->id);
        $q = $this->cbc($el, $credit ? 'CreditedQuantity' : 'InvoicedQuantity', $l->quantity);
        $q->setAttribute('unitCode', $l->unitCode);
        $this->amount($el, 'LineExtensionAmount', $l->netAmount);
        if ($l->allowance !== '' && !Dec::of($l->allowance)->isZero()) {
            $this->allowanceCharge($el, false, $l->allowance);
        }
        if ($l->charge !== '' && !Dec::of($l->charge)->isZero()) {
            $this->allowanceCharge($el, true, $l->charge);
        }
        $item = $this->cac($el, 'Item');
        $this->cbc($item, 'Description', $l->description);
        $this->cbc($item, 'Name', $l->itemName);
        $this->taxCategory($item, 'ClassifiedTaxCategory', $l->vatCategory, $l->vatRate, $l->exemptionReasonCode, $l->exemptionReasonText);

        $price = $this->cac($el, 'Price');
        $this->amount($price, 'PriceAmount', $l->price, null, false);
        $bq = $this->cbc($price, 'BaseQuantity', $l->baseQuantity ?: '1');
        $bq->setAttribute('unitCode', $l->unitCode);
        // Item gross price (IBT-148) is mandatory in the MoF field list; it goes in the price allowance's BaseAmount.
        // ASSUMPTION: a zero price discount is written when there is none, so the gross price is always present.
        $gross = $l->grossPrice !== '' ? $l->grossPrice : $l->price;
        $pa = $this->cac($price, 'AllowanceCharge');
        $this->cbc($pa, 'ChargeIndicator', 'false');
        $this->amount($pa, 'Amount', $l->priceDiscount !== '' ? $l->priceDiscount : '0', null, false);
        $this->amount($pa, 'BaseAmount', $gross, null, false);

        // UAE line amounts in AED: BTAE-10 (line amount with VAT) and BTAE-08 (line VAT).
        $ext = $this->cac($el, 'ItemPriceExtension');
        $this->amount($ext, 'Amount', $l->netAmountAed, 'AED');
        $this->amount($this->cac($ext, 'TaxTotal'), 'TaxAmount', $l->vatAmountAed, 'AED');
    }

    private function taxCategory(DOMElement $parent, string $name, string $cat, string $rate, string $exCode, string $exText): void
    {
        $tc = $this->cac($parent, $name);
        $this->cbc($tc, 'ID', $cat);
        if (!in_array($cat, ['E', 'O'], true)) {
            $this->cbc($tc, 'Percent', $rate !== '' ? (string) Dec::of($rate)->toScale(2) : '0.00');
        }
        if ($cat === 'E') {
            if ($exCode !== '') {
                $this->cbc($tc, 'TaxExemptionReasonCode', $exCode);
            }
            if ($exText !== '') {
                $this->cbc($tc, 'TaxExemptionReason', $exText);
            }
        }
        $this->cbc($this->cac($tc, 'TaxScheme'), 'ID', 'VAT');
    }

    private function allowanceCharge(DOMElement $parent, bool $charge, string $amount): void
    {
        $ac = $this->cac($parent, 'AllowanceCharge');
        $this->cbc($ac, 'ChargeIndicator', $charge ? 'true' : 'false');
        $this->cbc($ac, 'AllowanceChargeReason', $charge ? 'Charge' : 'Discount');
        $this->amount($ac, 'Amount', $amount);
    }

    private function amount(DOMElement $parent, string $name, string $value, ?string $currency = null, bool $round = true): DOMElement
    {
        $v = $round ? Dec::money($value) : (string) Dec::of($value);
        $el = $this->cbc($parent, $name, $v);
        $el->setAttribute('currencyID', $currency ?? $this->cur);
        return $el;
    }

    private function cbc(DOMElement $parent, string $name, string $value): DOMElement
    {
        $el = $this->doc->createElementNS(self::NS_CBC, 'cbc:' . $name);
        $el->appendChild($this->doc->createTextNode($value));
        $parent->appendChild($el);
        return $el;
    }

    private function cac(DOMElement $parent, string $name): DOMElement
    {
        $el = $this->doc->createElementNS(self::NS_CAC, 'cac:' . $name);
        $parent->appendChild($el);
        return $el;
    }
}
