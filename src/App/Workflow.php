<?php

declare(strict_types=1);

namespace TaxBridge\App;

use DateTimeImmutable;
use RuntimeException;
use TaxBridge\Domain\Codes;
use TaxBridge\Domain\Invoice;
use TaxBridge\Domain\InvoiceLine;
use TaxBridge\Enrich\Enricher;
use TaxBridge\Import\ColumnMapper;
use TaxBridge\Import\InvoiceAssembler;
use TaxBridge\Import\TableReader;
use TaxBridge\Provider\AspAdapter;
use TaxBridge\Provider\StatusEvent;
use TaxBridge\Storage\Store;
use TaxBridge\Validation\Context;
use TaxBridge\Validation\Finding;
use TaxBridge\Validation\Validator;
use TaxBridge\Xml\UblWriter;
use TaxBridge\Xml\XmlGate;
use ZipArchive;

/**
 * The whole flow in one place, independent of the web layer:
 * upload -> map columns -> assemble -> enrich -> validate -> fix -> XML -> final check -> hand to ASP -> status.
 * A Laravel port keeps this class and replaces the router and views.
 */
final class Workflow
{
    public function __construct(
        public readonly Store $store,
        public readonly AspAdapter $asp,
        public readonly XmlGate $gate,
        public readonly Validator $validator = new Validator(),
        private readonly ?DateTimeImmutable $today = null,
    ) {
    }

    // ---- upload and mapping ----------------------------------------------------

    public function upload(string $path, string $originalName): int
    {
        $table = (new TableReader())->read($path, $originalName);
        if ($table['headers'] === [] || $table['rows'] === []) {
            throw new RuntimeException('No rows found in this file. Check that the first sheet has a header row and data under it.');
        }
        return $this->store->createBatch($originalName, $table);
    }

    /** @return array{mapping: array<int,string>, preset: ?string, template: ?string} */
    public function suggestMapping(int $batchId, ?string $preset = null): array
    {
        $b = $this->batchOrFail($batchId);
        $mapper = new ColumnMapper();
        $headers = $b['table']['headers'];
        if ($preset === null && ($t = $this->store->templateFor($headers))) {
            return ['mapping' => array_map('strval', $t['mapping']), 'preset' => null, 'template' => $t['name']];
        }
        $preset ??= $mapper->detectPreset($headers);
        return ['mapping' => $mapper->suggest($headers, $b['table']['rows'], $preset), 'preset' => $preset, 'template' => null];
    }

    /**
     * Builds invoices from the batch with this mapping, then enriches and validates each.
     * Re-running replaces the batch's invoices that have not been sent yet.
     */
    public function applyMapping(int $batchId, array $mapping, ?string $preset = null, string $saveAs = ''): int
    {
        $b = $this->batchOrFail($batchId);
        $mapping = array_filter(array_map('strval', $mapping), fn ($f) => $f !== '');
        $this->store->setBatchMapping($batchId, $mapping, $preset);
        if (trim($saveAs) !== '') {
            $this->store->saveTemplate(trim($saveAs), $b['table']['headers'], $mapping);
        }
        $this->store->clearBatchInvoices($batchId);
        $invoices = (new InvoiceAssembler())->assemble($b['table'], $mapping);
        foreach ($invoices as $inv) {
            $id = $this->store->saveInvoice(null, $batchId, $inv, []);
            $this->process($id, $inv, learnBuyer: true);
        }
        $this->store->audit(null, 'batch.mapped', "#$batchId: " . count($invoices) . ' invoices');
        return count($invoices);
    }

    // ---- enrich and validate -------------------------------------------------------

    /** @return Finding[] */
    public function process(int $id, ?Invoice $inv = null, bool $learnBuyer = false): array
    {
        $row = $this->store->invoice($id);
        if (!$row) {
            throw new RuntimeException("Invoice $id not found");
        }
        $inv ??= $row['invoice'];
        if (in_array($inv->status, [Invoice::STATUS_SENT, Invoice::STATUS_ACCEPTED, Invoice::STATUS_DELIVERED, Invoice::STATUS_REPORTED], true)) {
            return $row['findings']; // sent documents are never changed
        }
        $company = $this->store->company();
        $enricher = new Enricher($company, $this->store, $this->asp);
        $enricher->enrich($inv);
        $findings = $this->validator->validate($inv, $this->context($id));
        $inv->status = Validator::statusFor($findings);
        $this->store->saveInvoice($id, $row['batch_id'], $inv, $findings);

        // Learn new buyers from clean data, so the next file needs fewer fixes. Never overwrite a saved buyer here.
        if ($learnBuyer && $inv->buyer->name !== '' && $this->store->findBuyer($inv->buyer->name, $inv->buyer->trn) === null) {
            $buyerErrors = array_filter($findings, fn (Finding $f) => $f->severity !== Finding::WARNING && str_starts_with($f->field, 'buyer_'));
            if ($buyerErrors === []) {
                $this->store->saveBuyer($inv->buyer);
            }
        }
        return $findings;
    }

    public function context(?int $exceptId = null): Context
    {
        return new Context($this->store->company(), $this->store, $this->store->sentNumbers($exceptId), $this->today);
    }

    /** Re-checks every unsent invoice, e.g. after the company profile or the buyer directory changed. */
    public function reprocessAll(): int
    {
        $n = 0;
        foreach ($this->store->invoices(null, [Invoice::STATUS_DRAFT, Invoice::STATUS_NEEDS_FIXES, Invoice::STATUS_BLOCKED, Invoice::STATUS_READY, Invoice::STATUS_REJECTED]) as $r) {
            $this->process($r['id']);
            $n++;
        }
        return $n;
    }

    /**
     * Applies edits from the fix form. Only fields the user typed are changed.
     * @param array $in header fields, buyer fields and lines[i][field]
     */
    public function edit(int $id, array $in, bool $saveBuyer = false): array
    {
        $row = $this->store->invoice($id) ?? throw new RuntimeException("Invoice $id not found");
        $inv = $row['invoice'];
        if ($row['submission_id'] !== null && $inv->status !== Invoice::STATUS_REJECTED) {
            throw new RuntimeException('This invoice has been sent and cannot be changed. Issue a credit note instead.');
        }
        $before = $inv->toArray();
        foreach (['number', 'issueDate', 'dueDate', 'currency', 'exchangeRate', 'transactionFlags', 'paymentMeansCode', 'buyerReference',
                     'purchaseOrder', 'precedingInvoiceNumber', 'precedingInvoiceDate', 'creditReasonCode', 'creditReasonText', 'typeCode'] as $k) {
            if (array_key_exists($k, $in)) {
                $inv->$k = trim((string) $in[$k]);
            }
        }
        foreach ((array) ($in['buyer'] ?? []) as $k => $v) {
            if (property_exists($inv->buyer, $k) && $k !== 'onPeppol') {
                $inv->buyer->$k = trim((string) $v);
            }
        }
        foreach ((array) ($in['lines'] ?? []) as $i => $fields) {
            if (!isset($inv->lines[(int) $i])) {
                continue;
            }
            $line = $inv->lines[(int) $i];
            $was = [$line->quantity, $line->price, $line->allowance, $line->charge, $line->vatRate, $line->vatCategory];
            foreach ((array) $fields as $k => $v) {
                if (in_array($k, ['itemName', 'description', 'quantity', 'unitCode', 'price', 'grossPrice', 'priceDiscount', 'allowance', 'charge',
                        'vatCategory', 'vatRate', 'exemptionReasonCode', 'exemptionReasonText'], true)) {
                    $line->$k = trim((string) $v);
                }
            }
            // The user's edit replaces the figure from the file, so stop comparing against the file.
            if (!empty($fields['acceptCalculated']) || $was !== [$line->quantity, $line->price, $line->allowance, $line->charge, $line->vatRate, $line->vatCategory]) {
                $line->sourceNetAmount = '';
                $line->sourceVatAmount = '';
                $inv->sourceTotal = '';
            }
        }
        $inv->importIssues = array_values(array_filter($inv->importIssues, fn ($x) => !$this->touched($x['field'] ?? '', $in)));
        $changed = $this->diff($before, $inv->toArray());
        $findings = $this->process($id, $inv);
        if ($saveBuyer && $inv->buyer->name !== '') {
            $this->store->saveBuyer($inv->buyer);
        }
        $this->store->audit($id, 'invoice.edited', implode(', ', $changed));
        return $findings;
    }

    /** Copies one buyer field from this invoice to every unsent invoice of the same buyer, and saves it in the directory. */
    public function applyBuyerToAll(int $id): int
    {
        $src = ($this->store->invoice($id) ?? throw new RuntimeException('Not found'))['invoice'];
        $this->store->saveBuyer($src->buyer);
        $n = 0;
        foreach ($this->store->invoices(null, [Invoice::STATUS_NEEDS_FIXES, Invoice::STATUS_BLOCKED, Invoice::STATUS_READY, Invoice::STATUS_DRAFT]) as $r) {
            $inv = $r['invoice'];
            if ($r['id'] === $id || \TaxBridge\Enrich\MemoryBuyerDirectory::key($inv->buyer->name) !== \TaxBridge\Enrich\MemoryBuyerDirectory::key($src->buyer->name)) {
                continue;
            }
            $endpoint = [$inv->buyer->endpointScheme, $inv->buyer->endpointId];
            $inv->buyer = clone $src->buyer;
            [$inv->buyer->endpointScheme, $inv->buyer->endpointId] = $endpoint[1] !== '' ? $endpoint : [$src->buyer->endpointScheme, $src->buyer->endpointId];
            $this->process($r['id'], $inv);
            $n++;
        }
        $this->store->audit($id, 'buyer.applied_to_all', $src->buyer->name . " ($n invoices)");
        return $n;
    }

    // ---- XML and hand-off -----------------------------------------------------------

    public function xml(int $id): string
    {
        $row = $this->store->invoice($id) ?? throw new RuntimeException('Not found');
        return (new UblWriter())->write($row['invoice']);
    }

    /**
     * Sends one Ready invoice to the partner ASP after the final XML check.
     * @return array{ok:bool, message:string}
     */
    public function send(int $id): array
    {
        $row = $this->store->invoice($id) ?? throw new RuntimeException('Not found');
        $inv = $row['invoice'];
        if ($row['submission_id'] !== null && $inv->status !== Invoice::STATUS_REJECTED) {
            return ['ok' => false, 'message' => "{$inv->number} was already sent."];
        }
        // Validate again right before sending: the profile, directory or date may have changed.
        $findings = $this->process($id);
        if (Validator::statusFor($findings) !== Invoice::STATUS_READY) {
            return ['ok' => false, 'message' => "{$inv->number} is not ready. Fix the errors first."];
        }
        $inv = $this->store->invoice($id)['invoice'];
        $xml = (new UblWriter())->write($inv);
        $gateFindings = $this->gate->check($xml);
        if ($gateFindings !== []) {
            $inv->status = Invoice::STATUS_NEEDS_FIXES;
            $this->store->saveInvoice($id, $row['batch_id'], $inv, array_merge($findings, $gateFindings));
            $this->store->audit($id, 'xml.gate_failed', count($gateFindings) . ' problems in ' . $this->gate->name());
            return ['ok' => false, 'message' => "{$inv->number} failed the final XML check."];
        }
        $receipt = $this->asp->submit($inv->seller->endpointScheme . ':' . $inv->seller->endpointId, $inv->number, $xml);
        if (!$receipt->accepted) {
            $msg = implode('; ', array_map(fn ($e) => $e['code'] . ' ' . $e['message'], $receipt->errors));
            $this->store->audit($id, 'asp.refused', $msg);
            return ['ok' => false, 'message' => "The provider refused {$inv->number}: $msg"];
        }
        $this->store->setSubmission($id, $receipt->submissionId, Invoice::STATUS_SENT);
        $this->store->replaceEvents($id, [new StatusEvent(StatusEvent::SENT, 'partner', gmdate(DATE_ATOM), 'Handed to ' . $this->asp->name())]);
        $this->store->audit($id, 'asp.submitted', $receipt->submissionId);
        return ['ok' => true, 'message' => "{$inv->number} sent to the provider."];
    }

    /** @return array{sent:int, skipped:int, messages:string[]} */
    public function sendReady(?int $batchId = null): array
    {
        $sent = $skipped = 0;
        $messages = [];
        foreach ($this->store->invoices($batchId, [Invoice::STATUS_READY]) as $r) {
            $res = $this->send($r['id']);
            $res['ok'] ? $sent++ : $skipped++;
            if (!$res['ok']) {
                $messages[] = $res['message'];
            }
        }
        return ['sent' => $sent, 'skipped' => $skipped, 'messages' => $messages];
    }

    /** Asks the provider for news and updates the timeline and status. */
    public function refresh(int $id): string
    {
        $row = $this->store->invoice($id) ?? throw new RuntimeException('Not found');
        if ($row['submission_id'] === null) {
            return $row['invoice']->status;
        }
        $events = $this->asp->fetchStatus($row['submission_id']);
        if ($events === []) {
            return $row['invoice']->status;
        }
        $this->store->replaceEvents($id, $events);
        $last = end($events);
        $status = match ($last->state) {
            StatusEvent::ACCEPTED => Invoice::STATUS_ACCEPTED,
            StatusEvent::DELIVERED => Invoice::STATUS_DELIVERED,
            StatusEvent::REPORTED => Invoice::STATUS_REPORTED,
            StatusEvent::REJECTED => Invoice::STATUS_REJECTED,
            default => Invoice::STATUS_SENT,
        };
        if ($status !== $row['invoice']->status) {
            $this->store->setStatus($id, $status);
            $this->store->audit($id, 'status.' . $status, $last->detail . ($last->errors ? ': ' . implode('; ', array_column($last->errors, 'code')) : ''));
        }
        if ($status === Invoice::STATUS_REJECTED) {
            $this->store->clearSubmission($id);
        }
        return $status;
    }

    public function refreshAll(): int
    {
        $n = 0;
        foreach ($this->store->invoices(null, [Invoice::STATUS_SENT, Invoice::STATUS_ACCEPTED, Invoice::STATUS_DELIVERED]) as $r) {
            $this->refresh($r['id']);
            $n++;
        }
        return $n;
    }

    // ---- credit notes ------------------------------------------------------------------

    /** Starts a full credit note against a sent invoice. The user adjusts lines and reason before sending. */
    public function creditNoteFrom(int $id): int
    {
        $src = ($this->store->invoice($id) ?? throw new RuntimeException('Not found'))['invoice'];
        if ($src->isCreditNote()) {
            throw new RuntimeException('A credit note cannot be credited.');
        }
        $cn = new Invoice();
        $cn->typeCode = Codes::TYPE_CREDIT_NOTE;
        $cn->number = 'CN-' . $src->number;
        $cn->issueDate = ($this->today ?? new DateTimeImmutable('today'))->format('Y-m-d');
        $cn->currency = $src->currency;
        $cn->exchangeRate = $src->exchangeRate;
        $cn->transactionFlags = $src->transactionFlags;
        $cn->paymentMeansCode = $src->paymentMeansCode;
        $cn->buyer = clone $src->buyer;
        $cn->precedingInvoiceNumber = $src->number;
        $cn->precedingInvoiceDate = $src->issueDate;
        foreach ($src->lines as $l) {
            $n = InvoiceLine::fromArray($l->toArray());
            $n->sourceNetAmount = $n->sourceVatAmount = '';
            $n->sourceRow = 0;
            $cn->lines[] = $n;
        }
        $newId = $this->store->saveInvoice(null, null, $cn, []);
        $this->process($newId, $cn);
        $this->store->audit($newId, 'credit_note.created', 'from ' . $src->number);
        return $newId;
    }

    // ---- export and readiness -------------------------------------------------------------

    /** Zip of XML for every invoice that passes validation in the batch (or all), plus an index CSV. Returns the zip path. */
    public function exportZip(?int $batchId, string $dir): string
    {
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $path = rtrim($dir, '/') . '/tax-bridge-export-' . ($batchId ?? 'all') . '-' . gmdate('Ymd-His') . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export file.');
        }
        $index = fopen('php://temp', 'w+');
        fputcsv($index, ['invoice_number', 'type', 'status', 'issue_date', 'buyer', 'currency', 'total_excl_vat', 'vat', 'total_incl_vat', 'file', 'errors'], ',', '"', '');
        $writer = new UblWriter();
        foreach ($this->store->invoices($batchId) as $r) {
            $inv = $r['invoice'];
            $errors = count(array_filter($r['findings'], fn (Finding $f) => $f->severity !== Finding::WARNING));
            $file = '';
            if ($errors === 0) {
                $file = preg_replace('/[^A-Za-z0-9._-]+/', '_', $inv->number) . '.xml';
                $zip->addFromString('xml/' . $file, $writer->write($inv));
            }
            fputcsv($index, [$inv->number, $inv->isCreditNote() ? 'credit note' : 'invoice', Invoice::STATUS_LABELS[$inv->status] ?? $inv->status,
                $inv->issueDate, $inv->buyer->name, $inv->currency, $inv->taxExclusive, $inv->taxTotal, $inv->taxInclusive, $file, $errors], ',', '"', '');
        }
        rewind($index);
        $zip->addFromString('index.csv', "\xEF\xBB\xBF" . stream_get_contents($index));
        $zip->close();
        return $path;
    }

    /** The readiness check from the spec: what still stands between this company and its first e-invoice. */
    public function readiness(): array
    {
        $c = $this->store->company();
        $checks = [];
        $checks[] = ['Company profile complete (name, TRN, trade licence, address, emirate)', $c->isComplete(), 'Fill in the company profile.'];
        $checks[] = ['TRN has the right shape (15 digits, starts with 1, ends with 03)', (bool) preg_match('/^1\d{12}03$/', $c->trn), 'Check the TRN on your VAT certificate.'];
        $checks[] = ['Peppol address derived from the TRN', $c->trn !== '' && $c->peppolEndpoint() !== '', 'Comes from the TRN.'];
        $checks[] = ['Provider connected', true, 'Using ' . $this->asp->name() . '. Replace with a real partner adapter before go-live.'];
        $all = $this->store->invoices();
        $ready = count(array_filter($all, fn ($r) => $r['invoice']->status === Invoice::STATUS_READY || $r['submission_id'] !== null));
        $checks[] = ['At least one invoice file imported and checked', $all !== [], 'Upload a sample export from your accounting software.'];
        $checks[] = ['At least one invoice passes every check', $ready > 0, 'Fix the errors shown on the batch page.'];
        $checks[] = ['At least one test invoice sent and reported', count($this->store->invoices(null, [Invoice::STATUS_REPORTED])) > 0, 'Send a Ready invoice and refresh its status.'];
        $checks[] = ['Buyers saved in the directory', count($this->store->buyers()) > 0, 'Buyers are saved as you import clean invoices.'];
        return array_map(fn ($x) => ['label' => $x[0], 'ok' => $x[1], 'hint' => $x[2]], $checks);
    }

    // ---- helpers ------------------------------------------------------------------------------

    private function batchOrFail(int $id): array
    {
        return $this->store->batch($id) ?? throw new RuntimeException("Upload $id not found");
    }

    private function touched(string $field, array $in): bool
    {
        $map = ['issue_date' => 'issueDate', 'due_date' => 'dueDate', 'exchange_rate' => 'exchangeRate', 'preceding_invoice_date' => 'precedingInvoiceDate'];
        if (isset($map[$field])) {
            return array_key_exists($map[$field], $in);
        }
        return isset($in['lines']) && in_array($field, ['quantity', 'unit_price', 'line_discount', 'line_charge', 'vat_rate', 'line_net', 'vat_amount', 'invoice_total'], true);
    }

    private function diff(array $a, array $b, string $prefix = ''): array
    {
        $out = [];
        foreach ($b as $k => $v) {
            $old = $a[$k] ?? null;
            if (is_array($v)) {
                if (in_array($k, ['autoFixes', 'importIssues', 'vatBreakdown', 'sourceColumns'], true)) {
                    continue;
                }
                $out = array_merge($out, $this->diff((array) $old, $v, $prefix . $k . '.'));
            } elseif ((string) $old !== (string) $v && !in_array($k, ['status', 'netAmount', 'vatAmount', 'netAmountAed', 'vatAmountAed'], true)) {
                $out[] = $prefix . $k . ': "' . $old . '" → "' . $v . '"';
            }
        }
        return $out;
    }
}
