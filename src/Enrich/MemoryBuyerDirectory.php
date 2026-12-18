<?php

declare(strict_types=1);

namespace TaxBridge\Enrich;

use TaxBridge\Domain\Party;

final class MemoryBuyerDirectory implements BuyerDirectory
{
    /** @var array<string, Party> keyed by normalised name */
    private array $buyers = [];

    public static function key(string $name): string
    {
        $n = mb_strtolower(trim($name));
        $n = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $n) ?? $n;
        $n = preg_replace('/\b(llc|l l c|fze|fzco|fz llc|fz|co|company|est|establishment|trading|ltd|limited|the)\b/u', ' ', $n) ?? $n;
        return trim(preg_replace('/\s+/', ' ', $n) ?? $n);
    }

    public function findBuyer(string $name, string $trn): ?Party
    {
        if ($trn !== '') {
            foreach ($this->buyers as $b) {
                if ($b->trn === $trn) {
                    return clone $b;
                }
            }
        }
        $k = self::key($name);
        return ($k !== '' && isset($this->buyers[$k])) ? clone $this->buyers[$k] : null;
    }

    public function saveBuyer(Party $buyer): void
    {
        $this->buyers[self::key($buyer->name)] = clone $buyer;
    }
}
