<?php

declare(strict_types=1);

namespace TaxBridge\Domain;

/** The seller's own profile, entered once during onboarding. */
final class Company
{
    public string $legalName = '';
    public string $trn = '';
    public string $tradeLicence = '';
    public string $legalIdType = 'TL';
    public string $legalIdAuthority = '';
    public string $street = '';
    public string $city = '';
    public string $emirate = '';
    public string $countryCode = 'AE';
    public string $email = '';
    public string $defaultPaymentMeans = '30';
    public string $defaultPaymentTermsDays = '30';
    /** True if this company is in a Free Zone: sets the Free Zone flag by default. */
    public bool $freeZone = false;

    public function tin(): string
    {
        return strlen($this->trn) >= 10 ? substr($this->trn, 0, 10) : '';
    }

    public function peppolEndpoint(): string
    {
        return $this->tin() === '' ? '' : Codes::SCHEME_UAE . ':' . $this->tin();
    }

    public function isComplete(): bool
    {
        return $this->legalName !== '' && $this->trn !== '' && $this->tradeLicence !== ''
            && $this->street !== '' && $this->city !== '' && $this->emirate !== '';
    }

    public function toSeller(): Party
    {
        $p = new Party();
        $p->name = $this->legalName;
        $p->trn = $this->trn;
        $p->endpointScheme = Codes::SCHEME_UAE;
        $p->endpointId = $this->tin();
        $p->legalId = $this->tradeLicence;
        $p->legalIdType = $this->legalIdType;
        $p->legalIdAuthority = $this->legalIdAuthority;
        $p->street = $this->street;
        $p->city = $this->city;
        $p->emirate = $this->emirate;
        $p->countryCode = $this->countryCode ?: 'AE';
        $p->email = $this->email;
        return $p;
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public static function fromArray(array $a): self
    {
        $c = new self();
        foreach ($a as $k => $v) {
            if (property_exists($c, $k)) {
                $c->$k = $k === 'freeZone' ? (bool) $v : trim((string) ($v ?? ''));
            }
        }
        return $c;
    }
}
