<?php

declare(strict_types=1);

namespace TaxBridge\Domain;

/** Seller or buyer on an invoice (IBG-04 / IBG-07). */
final class Party
{
    public string $name = '';
    /** VAT TRN, IBT-031 / IBT-048 (15 digits). */
    public string $trn = '';
    /** Peppol endpoint, IBT-034 / IBT-049, and its scheme. */
    public string $endpointId = '';
    public string $endpointScheme = '';
    /** Legal registration, IBT-030 / IBT-047, type BTAE-15 / BTAE-16, authority BTAE-12 / BTAE-11 (or passport country BTAE-18 / BTAE-19). */
    public string $legalId = '';
    public string $legalIdType = '';
    public string $legalIdAuthority = '';
    public string $street = '';
    public string $street2 = '';
    public string $city = '';
    public string $emirate = '';
    public string $postalZone = '';
    public string $countryCode = '';
    public string $email = '';
    /** Buyer only: is the buyer reachable on Peppol? null = unknown. */
    public ?bool $onPeppol = null;

    public function tin(): string
    {
        return strlen($this->trn) >= 10 ? substr($this->trn, 0, 10) : '';
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public static function fromArray(array $a): self
    {
        $p = new self();
        foreach ($a as $k => $v) {
            if (property_exists($p, $k)) {
                $p->$k = $k === 'onPeppol' ? ($v === null ? null : (bool) $v) : (string) ($v ?? '');
            }
        }
        return $p;
    }
}
