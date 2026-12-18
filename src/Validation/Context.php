<?php

declare(strict_types=1);

namespace TaxBridge\Validation;

use DateTimeImmutable;
use TaxBridge\Domain\Company;
use TaxBridge\Enrich\BuyerDirectory;

/** What rules may look at besides the invoice itself. */
final class Context
{
    public readonly DateTimeImmutable $today;

    /**
     * @param string[] $sentNumbers invoice numbers already sent for this company
     */
    public function __construct(
        public readonly ?Company $company = null,
        public readonly ?BuyerDirectory $directory = null,
        public readonly array $sentNumbers = [],
        ?DateTimeImmutable $today = null,
    ) {
        $this->today = $today ?? new DateTimeImmutable('today');
    }
}
