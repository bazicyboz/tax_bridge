<?php

declare(strict_types=1);

namespace TaxBridge\Enrich;

use TaxBridge\Domain\Party;

/** Buyer details learned once and reused (TRN, emirate, legal ID, endpoint). */
interface BuyerDirectory
{
    /** Find a saved buyer by TRN first, then by name. */
    public function findBuyer(string $name, string $trn): ?Party;

    public function saveBuyer(Party $buyer): void;
}
