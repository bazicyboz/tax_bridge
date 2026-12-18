<?php

declare(strict_types=1);

namespace TaxBridge\Enrich;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use TaxBridge\Domain\Codes;
use TaxBridge\Domain\Company;
use TaxBridge\Domain\Invoice;
use TaxBridge\Domain\Party;
use TaxBridge\Provider\ParticipantLookup;
use TaxBridge\Support\Dec;

/**
 * Fills the required fields that a spreadsheet does not hold, from the company
 * profile, the buyer directory and safe defaults, then recalculates every amount
 * from the lines. Every change is recorded in $invoice->autoFixes so the user can see it.
 *
 * Rule from the MVP spec: auto-fixes never change an amount or a VAT category the
 * user chose. Anything that would is left for validation to raise.
 */
final class Enricher
{
    public function __construct(
        private readonly Company $company,
        private readonly ?BuyerDirectory $directory = null,
        private readonly ?ParticipantLookup $lookup = null,
    ) {
    }

    public function enrich(Invoice $inv): void
    {
        $inv->autoFixes = [];
        $fix = function (string $field, string $from, string $to, string $why) use ($inv): void {
            $inv->autoFixes[] = ['field' => $field, 'from' => $from, 'to' => $to, 'why' => $why];
        };

        // Seller always comes from the profile.
        $inv->seller = $this->company->toSeller();
        $inv->seller->emirate = $this->emirateCode($inv->seller->emirate) ?? $inv->seller->emirate;

        // Document defaults.
        $inv->customizationId = Codes::CUSTOMIZATION_ID;
        $inv->profileId = Codes::PROFILE_ID;
        if ($inv->typeCode === '') {
            $inv->typeCode = Codes::TYPE_TAX_INVOICE;
        }
        if ($inv->uuid === '') {
            $inv->uuid = self::uuid4();
        }
        $inv->number = trim($inv->number);
        if ($inv->currency === '') {
            $inv->currency = 'AED';
            $fix('currency', '', 'AED', 'No currency in the file, so AED was used.');
        }
        $inv->currency = strtoupper(trim($inv->currency));
        if ($inv->currency === 'AED') {
            $inv->exchangeRate = '';
        }
        if ($inv->transactionFlags === '') {
            $inv->transactionFlags = '00000000';
            if ($this->company->freeZone) {
                $inv->setFlag('free_zone', true);
                $fix('transaction_flags', '', $inv->transactionFlags, 'Your company is in a Free Zone, so the Free Zone flag was set.');
            }
        }
        if ($inv->paymentMeansCode === '') {
            $inv->paymentMeansCode = $this->company->defaultPaymentMeans ?: '30';
            $fix('payment_means', '', $inv->paymentMeansCode, 'Payment means taken from your company settings.');
        } else {
            $inv->paymentMeansCode = $this->paymentMeansCode($inv->paymentMeansCode);
        }
        if ($inv->dueDate === '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $inv->issueDate)) {
            $days = (int) ($this->company->defaultPaymentTermsDays ?: 30);
            $inv->dueDate = (new DateTimeImmutable($inv->issueDate))->modify("+$days days")->format('Y-m-d');
            $fix('due_date', '', $inv->dueDate, "No due date in the file, so your standard $days-day terms were used.");
        }

        $this->enrichBuyer($inv, $fix);
        $this->enrichLines($inv, $fix);
        $this->calculate($inv);
    }

    private function enrichBuyer(Invoice $inv, callable $fix): void
    {
        $b = $inv->buyer;
        foreach (['name', 'trn', 'legalId', 'legalIdType', 'legalIdAuthority', 'street', 'city', 'emirate', 'countryCode', 'endpointId', 'email'] as $p) {
            $b->$p = trim($b->$p);
        }
        if ($b->trn !== '') {
            $clean = preg_replace('/\D/', '', $b->trn) ?? '';
            if ($clean !== $b->trn && strlen($clean) === 15) {
                $fix('buyer_trn', $b->trn, $clean, 'Removed spaces and symbols from the TRN.');
                $b->trn = $clean;
            }
        }

        if ($this->directory !== null && $b->name !== '') {
            $saved = $this->directory->findBuyer($b->name, $b->trn);
            if ($saved !== null) {
                foreach (['trn' => 'buyer_trn', 'legalId' => 'buyer_legal_id', 'legalIdType' => 'buyer_legal_id_type', 'legalIdAuthority' => 'buyer_legal_id_type',
                          'street' => 'buyer_street', 'city' => 'buyer_city', 'emirate' => 'buyer_emirate', 'countryCode' => 'buyer_country',
                          'endpointId' => 'buyer_endpoint', 'endpointScheme' => 'buyer_endpoint', 'email' => 'buyer_email'] as $p => $field) {
                    if ($b->$p === '' && $saved->$p !== '') {
                        $b->$p = $saved->$p;
                        if (!in_array($p, ['endpointScheme', 'legalIdAuthority'], true)) {
                            $fix($field, '', $saved->$p, 'Taken from your saved details for ' . $saved->name . '.');
                        }
                    }
                }
                if ($b->onPeppol === null) {
                    $b->onPeppol = $saved->onPeppol;
                }
            }
        }

        if ($b->countryCode !== '') {
            $code = $this->countryCode($b->countryCode);
            if ($code !== $b->countryCode) {
                $fix('buyer_country', $b->countryCode, $code, 'Country name changed to its 2-letter code.');
                $b->countryCode = $code;
            }
        }
        if ($b->emirate !== '') {
            $code = $this->emirateCode($b->emirate);
            if ($code !== null && $code !== $b->emirate) {
                $fix('buyer_emirate', $b->emirate, $code, 'Emirate name changed to its code.');
                $b->emirate = $code;
            }
        } elseif ($b->city !== '' && ($code = $this->emirateCode($b->city)) !== null) {
            $b->emirate = $code;
            $fix('buyer_emirate', '', $code, "The emirate was empty, and the city \"{$b->city}\" is in " . Codes::EMIRATES[$code] . '.');
        }
        if ($b->countryCode === '' && ($b->emirate !== '' || $b->trn !== '')) {
            $b->countryCode = 'AE';
            $fix('buyer_country', '', 'AE', 'The buyer has a UAE TRN or emirate, so the country was set to AE.');
        }
        if ($b->legalId !== '' && $b->legalIdType === '') {
            $b->legalIdType = 'TL';
            $fix('buyer_legal_id_type', '', 'TL', 'A legal ID was given without a type, so trade licence (TL) was assumed.');
        }
        $b->legalIdType = strtoupper($b->legalIdType);

        // Peppol endpoint (IBT-049).
        if ($b->endpointId !== '' && str_contains($b->endpointId, ':')) {
            [$scheme, $id] = explode(':', $b->endpointId, 2);
            $b->endpointScheme = trim($scheme);
            $b->endpointId = trim($id);
        }
        if ($b->endpointId === '') {
            $b->endpointScheme = Codes::SCHEME_UAE;
            if ($inv->flag('export') || ($b->countryCode !== '' && $b->countryCode !== 'AE')) {
                $b->endpointId = Codes::ENDPOINT_EXPORT;
                $why = 'Export or foreign buyer, so the Guidelines\' fixed export endpoint was used.';
            } elseif ($inv->flag('deemed_supply')) {
                $b->endpointId = Codes::ENDPOINT_DEEMED_SUPPLY;
                $why = 'Deemed supply, so the Guidelines\' fixed deemed-supply endpoint was used.';
            } elseif (preg_match('/^1\d{12}03$/', $b->trn)) {
                $tin = $b->tin();
                $on = $b->onPeppol ?? $this->lookup?->isOnPeppol(Codes::SCHEME_UAE, $tin);
                $b->onPeppol = $on;
                if ($on === false) {
                    $b->endpointId = Codes::ENDPOINT_NOT_ONBOARDED;
                    $why = 'The buyer is not on Peppol yet, so the fixed "not onboarded" endpoint was used. They may still need a PDF copy.';
                } else {
                    $b->endpointId = $tin;
                    $why = $on === true ? 'Buyer endpoint built from their TIN (found on Peppol).' : 'Buyer endpoint built from their TIN (Peppol registration not checked).';
                }
            } else {
                $b->endpointId = Codes::ENDPOINT_NOT_ONBOARDED;
                $why = 'No buyer TRN, so the fixed "not onboarded" endpoint was used.';
            }
            $fix('buyer_endpoint', '', $b->endpointScheme . ':' . $b->endpointId, $why);
        }
    }

    private function enrichLines(Invoice $inv, callable $fix): void
    {
        $credit = $inv->isCreditNote();
        foreach ($inv->lines as $l) {
            $at = 'line ' . $l->id;
            foreach (['itemName', 'description', 'unitCode', 'vatCategory', 'exemptionReasonCode', 'exemptionReasonText'] as $p) {
                $l->$p = trim($l->$p);
            }
            if ($l->itemName === '' && $l->description !== '') {
                $l->itemName = mb_substr($l->description, 0, 100);
                $fix('item_name', '', $l->itemName, "No item name on $at, so the description was used.");
            }
            if ($l->description === '' && $l->itemName !== '') {
                $l->description = $l->itemName;
                $fix('description', '', $l->description, "No description on $at, so the item name was used.");
            }
            if ($l->unitCode === '') {
                $l->unitCode = 'C62';
                $fix('unit', '', 'C62', "No unit on $at, so C62 (one unit) was used.");
            } else {
                $alias = Codes::UNIT_ALIASES[mb_strtolower($l->unitCode)] ?? null;
                if ($alias !== null && $alias !== $l->unitCode) {
                    $fix('unit', $l->unitCode, $alias, "Unit on $at changed to its UN/ECE code.");
                    $l->unitCode = $alias;
                } else {
                    $l->unitCode = strtoupper($l->unitCode);
                }
            }
            if ($l->baseQuantity === '' || Dec::of($l->baseQuantity)->isZero()) {
                $l->baseQuantity = '1';
            }
            if ($l->quantity === '' && $l->sourceNetAmount !== '' && ($l->price === '' || Dec::eq($l->price, $l->sourceNetAmount))) {
                $l->quantity = '1';
                $l->price = $l->sourceNetAmount;
                $fix('quantity', '', '1', "No quantity on $at, so 1 was used with the line amount as the price.");
            }
            if ($credit) {
                foreach (['quantity', 'price', 'sourceNetAmount', 'sourceVatAmount'] as $p) {
                    if ($l->$p !== '' && Dec::of($l->$p)->isNegative()) {
                        $l->$p = (string) Dec::of($l->$p)->abs();
                        if ($p === 'quantity') {
                            $fix('quantity', '-' . $l->$p, $l->$p, "Credit note amounts are sent as positive numbers ($at).");
                        }
                    }
                }
            }

            // VAT category: normalise words to codes, never guess between zero-rated, exempt and out of scope.
            $original = $l->vatCategory;
            $code = $this->vatCategoryCode($l->vatCategory);
            if ($code !== null && $code !== $original) {
                $l->vatCategory = $code;
                if ($original !== '') {
                    $fix('vat_category', $original, $code, "VAT category on $at changed to its code.");
                }
            }
            if ($l->vatCategory === '' && $l->vatRate !== '' && Dec::of($l->vatRate)->isEqualTo(5)) {
                $l->vatCategory = 'S';
                $fix('vat_category', '', 'S', "VAT rate on $at is 5%, so standard rate (S) was used.");
            }
            if ($l->vatRate === '') {
                if ($l->vatCategory === 'S') {
                    $l->vatRate = Codes::STANDARD_RATE;
                    $fix('vat_rate', '', '5.00', "Standard rate on $at, so 5.00% was used.");
                } elseif (in_array($l->vatCategory, ['Z', 'AE'], true)) {
                    $l->vatRate = '0.00';
                }
            } elseif (in_array($l->vatCategory, ['E', 'O'], true) && Dec::of($l->vatRate)->isZero()) {
                $l->vatRate = ''; // PINT AE: no rate on exempt / out-of-scope lines.
            } else {
                $l->vatRate = (string) Dec::of($l->vatRate)->toScale(max(2, Dec::scale($l->vatRate)));
            }
        }
    }

    /** Recalculate every amount from the lines. File totals are kept only to compare. */
    public function calculate(Invoice $inv): void
    {
        $fx = ($inv->currency !== 'AED' && $inv->exchangeRate !== '') ? Dec::of($inv->exchangeRate) : BigDecimal::one();
        $groups = [];
        $lineTotal = BigDecimal::zero();
        foreach ($inv->lines as $l) {
            $qty = Dec::of($l->quantity);
            $price = Dec::of($l->price);
            $base = Dec::of($l->baseQuantity ?: '1');
            if ($base->isZero()) {
                $base = BigDecimal::one();
            }
            $net = $qty->multipliedBy($price)->dividedBy($base, 10, RoundingMode::HALF_UP)
                ->minus(Dec::of($l->allowance))->plus(Dec::of($l->charge));
            $net = Dec::round2($net);
            $rate = $l->vatCategory === 'S' && $l->vatRate !== '' ? Dec::of($l->vatRate) : BigDecimal::zero();
            $vat = Dec::round2($net->multipliedBy($rate)->dividedBy(100, 10, RoundingMode::HALF_UP));
            $l->netAmount = (string) $net;
            $l->vatAmount = (string) $vat;
            $l->netAmountAed = (string) Dec::round2($net->plus($vat)->multipliedBy($fx));
            $l->vatAmountAed = (string) Dec::round2($vat->multipliedBy($fx));
            $lineTotal = $lineTotal->plus($net);

            $key = $l->vatCategory . '|' . $l->vatRate . '|' . ($l->vatCategory === 'E' ? $l->exemptionReasonCode : '');
            if (!isset($groups[$key])) {
                $groups[$key] = ['category' => $l->vatCategory, 'rate' => $l->vatRate, 'taxable' => BigDecimal::zero(), 'tax' => BigDecimal::zero(),
                    'exemptionReasonCode' => $l->vatCategory === 'E' ? $l->exemptionReasonCode : '', 'exemptionReasonText' => $l->vatCategory === 'E' ? $l->exemptionReasonText : ''];
            }
            $groups[$key]['taxable'] = $groups[$key]['taxable']->plus($net);
        }
        $taxTotal = BigDecimal::zero();
        $breakdown = [];
        foreach ($groups as $g) {
            $rate = $g['category'] === 'S' && $g['rate'] !== '' ? Dec::of($g['rate']) : BigDecimal::zero();
            $tax = Dec::round2($g['taxable']->multipliedBy($rate)->dividedBy(100, 10, RoundingMode::HALF_UP));
            $taxTotal = $taxTotal->plus($tax);
            $breakdown[] = ['category' => $g['category'], 'rate' => $g['rate'], 'taxable' => (string) Dec::round2($g['taxable']), 'tax' => (string) $tax,
                'exemptionReasonCode' => $g['exemptionReasonCode'], 'exemptionReasonText' => $g['exemptionReasonText']];
        }
        $inv->vatBreakdown = $breakdown;
        $inv->lineTotal = (string) Dec::round2($lineTotal);
        $inv->taxExclusive = $inv->lineTotal;
        $inv->taxTotal = (string) Dec::round2($taxTotal);
        $inv->taxInclusive = (string) Dec::round2($lineTotal->plus($taxTotal));
        $inv->payable = $inv->taxInclusive;
        $inv->taxTotalAed = (string) Dec::round2($taxTotal->multipliedBy($fx));
        $inv->taxInclusiveAed = (string) Dec::round2(Dec::of($inv->taxInclusive)->multipliedBy($fx));
    }

    public function emirateCode(string $v): ?string
    {
        $t = trim($v);
        if (isset(Codes::EMIRATES[strtoupper($t)])) {
            return strtoupper($t);
        }
        return Codes::EMIRATE_ALIASES[mb_strtolower($t)] ?? null;
    }

    private function countryCode(string $v): string
    {
        $t = trim($v);
        if (preg_match('/^[A-Za-z]{2}$/', $t)) {
            return strtoupper($t);
        }
        return Codes::COUNTRY_ALIASES[mb_strtolower($t)] ?? $t;
    }

    private function paymentMeansCode(string $v): string
    {
        $t = trim($v);
        if (isset(Codes::PAYMENT_MEANS[$t])) {
            return $t;
        }
        $n = mb_strtolower($t);
        return match (true) {
            str_contains($n, 'cash') => '10',
            str_contains($n, 'cheque'), str_contains($n, 'check') => '20',
            str_contains($n, 'card') => '48',
            str_contains($n, 'transfer'), str_contains($n, 'bank'), str_contains($n, 'wire') => '30',
            str_contains($n, 'direct debit') => '49',
            default => $t,
        };
    }

    public function vatCategoryCode(string $v): ?string
    {
        $t = mb_strtolower(trim($v));
        if ($t === '') {
            return null;
        }
        if (isset(Codes::VAT_CATEGORIES[strtoupper($t)])) {
            return strtoupper($t);
        }
        return match (true) {
            str_contains($t, 'reverse'), $t === 'rc', $t === 'rcm' => 'AE',
            str_contains($t, 'zero'), $t === 'zr', $t === '0%' => 'Z',
            str_contains($t, 'exempt'), $t === 'ex' => 'E',
            str_contains($t, 'out of scope'), str_contains($t, 'outside'), str_contains($t, 'not subject'), str_contains($t, 'no vat'), $t === 'os' => 'O',
            str_contains($t, 'standard'), $t === 'sr', str_contains($t, '5%'), $t === 'vat 5' => 'S',
            default => null,
        };
    }

    public static function uuid4(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
