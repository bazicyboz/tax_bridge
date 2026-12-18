<?php

declare(strict_types=1);

namespace TaxBridge\Provider;

use DateTimeImmutable;
use DOMDocument;

/**
 * Pretend partner ASP for development and demos. No network, no account, no keys.
 *
 * Behaviour:
 * - submit() refuses XML that does not parse or has no UUID (like a real ASP's door check).
 * - Each fetchStatus() call moves a document one step: sent -> accepted -> delivered -> reported to FTA.
 * - A document whose number contains "REJECT" is rejected by the buyer's ASP at the delivery step,
 *   with a PINT AE rule code, so the rejection path can be shown end to end.
 * - Peppol lookup answers from a small list of TINs (data/mock-peppol-directory.json); everyone else is "not on Peppol".
 */
final class MockAspAdapter implements AspAdapter
{
    private const STEPS = [StatusEvent::SENT, StatusEvent::ACCEPTED, StatusEvent::DELIVERED, StatusEvent::REPORTED];

    public function __construct(private readonly string $dir)
    {
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0775, true);
        }
    }

    public function name(): string
    {
        return 'Mock ASP (no real transmission)';
    }

    public function isOnPeppol(string $scheme, string $id): ?bool
    {
        $file = $this->dir . '/../mock-peppol-directory.json';
        $known = is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
        return in_array($id, $known, true);
    }

    public function submit(string $senderEndpoint, string $documentNumber, string $ublXml): SubmissionReceipt
    {
        $doc = new DOMDocument();
        if (!@$doc->loadXML($ublXml)) {
            return new SubmissionReceipt(false, '', [['code' => 'XML-PARSE', 'message' => 'Document is not well-formed XML']]);
        }
        $uuid = $doc->getElementsByTagNameNS('urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2', 'UUID')->item(0)?->textContent ?? '';
        if ($uuid === '') {
            return new SubmissionReceipt(false, '', [['code' => 'PINT-AE:IBR-193-AE', 'message' => 'Unique identifier number must be provided']]);
        }
        $id = 'MOCK-' . strtoupper(bin2hex(random_bytes(6)));
        $state = [
            'id' => $id, 'sender' => $senderEndpoint, 'number' => $documentNumber, 'step' => 0,
            'reject' => stripos($documentNumber, 'REJECT') !== false,
            'events' => [(new StatusEvent(StatusEvent::SENT, 'partner', $this->now(), 'Received by the partner ASP'))->toArray()],
        ];
        file_put_contents($this->dir . "/$id.json", json_encode($state, JSON_PRETTY_PRINT));
        file_put_contents($this->dir . "/$id.xml", $ublXml);
        return new SubmissionReceipt(true, $id, [], json_encode(['submissionId' => $id, 'status' => 'RECEIVED']) ?: '');
    }

    public function fetchStatus(string $submissionId): array
    {
        $file = $this->dir . '/' . basename($submissionId) . '.json';
        if (!is_file($file)) {
            return [];
        }
        $s = json_decode((string) file_get_contents($file), true);
        $last = end($s['events'])['state'] ?? StatusEvent::SENT;
        if (!in_array($last, [StatusEvent::REPORTED, StatusEvent::REJECTED], true)) {
            $s['step']++;
            $next = self::STEPS[min($s['step'], 3)];
            if ($s['reject'] && $next === StatusEvent::DELIVERED) {
                $s['events'][] = (new StatusEvent(StatusEvent::REJECTED, 'buyer_asp', $this->now(), "Rejected by the buyer's ASP",
                    [['code' => 'PINT-AE:IBR-128-AE', 'message' => 'Country subdivision must be a valid emirate code']]))->toArray();
            } else {
                $detail = match ($next) {
                    StatusEvent::ACCEPTED => 'Validated and accepted by the partner ASP',
                    StatusEvent::DELIVERED => "Delivered to the buyer's ASP over Peppol",
                    StatusEvent::REPORTED => 'FTA confirmed the tax data was reported',
                    default => '',
                };
                $source = $next === StatusEvent::REPORTED ? 'fta' : ($next === StatusEvent::DELIVERED ? 'buyer_asp' : 'partner');
                $s['events'][] = (new StatusEvent($next, $source, $this->now(), $detail))->toArray();
            }
            file_put_contents($file, json_encode($s, JSON_PRETTY_PRINT));
        }
        return array_map(fn ($e) => new StatusEvent($e['state'], $e['source'], $e['at'], $e['detail'] ?? '', $e['errors'] ?? []), $s['events']);
    }

    private function now(): string
    {
        return (new DateTimeImmutable())->format(DATE_ATOM);
    }
}
