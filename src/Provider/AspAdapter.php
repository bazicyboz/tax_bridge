<?php

declare(strict_types=1);

namespace TaxBridge\Provider;

/**
 * The only thing tax-bridge knows about the partner Accredited Service Provider.
 * One implementation per partner; switching partners is a configuration change.
 * The partner does Peppol transmission and FTA reporting; tax-bridge never does.
 */
interface AspAdapter extends ParticipantLookup
{
    public function name(): string;

    /**
     * Hand one UBL document to the partner.
     * @param string $senderEndpoint e.g. "0235:1001234567"
     */
    public function submit(string $senderEndpoint, string $documentNumber, string $ublXml): SubmissionReceipt;

    /**
     * Status events since the document was submitted, oldest first.
     * @return StatusEvent[]
     */
    public function fetchStatus(string $submissionId): array;
}
