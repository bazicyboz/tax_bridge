<?php

declare(strict_types=1);

namespace TaxBridge\Provider;

final class StatusEvent
{
    public const SENT = 'sent';
    public const ACCEPTED = 'accepted';
    public const DELIVERED = 'delivered';
    public const REPORTED = 'reported';
    public const REJECTED = 'rejected';

    /**
     * @param string $source partner | buyer_asp | fta
     * @param array<int, array{code:string, message:string}> $errors
     */
    public function __construct(
        public readonly string $state,
        public readonly string $source,
        public readonly string $at,
        public readonly string $detail = '',
        public readonly array $errors = [],
    ) {
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
