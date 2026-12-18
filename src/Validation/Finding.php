<?php

declare(strict_types=1);

namespace TaxBridge\Validation;

final class Finding
{
    public const ERROR = 'error';
    public const BLOCKED = 'blocked';
    public const WARNING = 'warning';

    public function __construct(
        public readonly string $ruleId,
        public readonly string $severity,
        public readonly string $field,
        public readonly string $message,
        public readonly string $messageAr,
        public readonly string $fixHint = '',
        public readonly string $businessTerm = '',
        public readonly string $lineId = '',
        public readonly int $row = 0,
        public readonly string $column = '',
        /** Short key for grouping the same cause across invoices, e.g. "IBR-128-AE|buyer_emirate". */
        public readonly string $cause = '',
        public readonly string $causeLabel = '',
    ) {
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public static function fromArray(array $a): self
    {
        return new self(
            (string) $a['ruleId'], (string) $a['severity'], (string) $a['field'], (string) $a['message'], (string) ($a['messageAr'] ?? ''),
            (string) ($a['fixHint'] ?? ''), (string) ($a['businessTerm'] ?? ''), (string) ($a['lineId'] ?? ''), (int) ($a['row'] ?? 0),
            (string) ($a['column'] ?? ''), (string) ($a['cause'] ?? ''), (string) ($a['causeLabel'] ?? ''),
        );
    }
}
