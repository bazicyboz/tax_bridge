<?php

declare(strict_types=1);

namespace TaxBridge\Provider;

final class SubmissionReceipt
{
    /**
     * @param array<int, array{code:string, message:string}> $errors partner error codes if refused at the door
     */
    public function __construct(
        public readonly bool $accepted,
        public readonly string $submissionId,
        public readonly array $errors = [],
        public readonly string $rawResponse = '',
    ) {
    }
}
