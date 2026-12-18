<?php

declare(strict_types=1);

namespace TaxBridge\Provider;

interface ParticipantLookup
{
    /** true = registered on Peppol, false = not registered, null = could not tell. */
    public function isOnPeppol(string $scheme, string $id): ?bool;
}
