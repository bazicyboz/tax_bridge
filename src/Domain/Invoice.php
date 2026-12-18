<?php

declare(strict_types=1);

namespace TaxBridge\Domain;

/**
 * The canonical invoice record. It mirrors the PINT AE fields so validation,
 * XML generation and the provider hand-off all read the same thing.
 */
final class Invoice
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_NEEDS_FIXES = 'needs_fixes';
    public const STATUS_BLOCKED = 'blocked';
    public const STATUS_READY = 'ready';
    public const STATUS_SENT = 'sent';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_REPORTED = 'reported';
    public const STATUS_REJECTED = 'rejected';

    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_NEEDS_FIXES => 'Needs fixes',
        self::STATUS_BLOCKED => 'Not supported yet',
        self::STATUS_READY => 'Ready',
        self::STATUS_SENT => 'Sent to ASP',
        self::STATUS_ACCEPTED => 'Accepted',
        self::STATUS_DELIVERED => 'Delivered',
        self::STATUS_REPORTED => 'Reported to FTA',
        self::STATUS_REJECTED => 'Rejected',
    ];

    public string $typeCode = Codes::TYPE_TAX_INVOICE;
    public string $number = '';
    public string $uuid = '';
    public string $issueDate = '';
    public string $dueDate = '';
    public string $currency = '';
    /** BTAE-04: units of AED per 1 unit of document currency. */
    public string $exchangeRate = '';
    /** BTAE-02, 8 x 0/1. */
    public string $transactionFlags = '';
    public string $paymentMeansCode = '';
    public string $customizationId = '';
    public string $profileId = '';
    public string $buyerReference = '';
    public string $purchaseOrder = '';
    public string $note = '';

    // Credit notes.
    public string $precedingInvoiceNumber = '';
    public string $precedingInvoiceDate = '';
    public string $creditReasonCode = '';
    public string $creditReasonText = '';

    public Party $seller;
    public Party $buyer;
    /** @var InvoiceLine[] */
    public array $lines = [];

    // Totals, calculated by the enricher.
    public string $lineTotal = '';
    public string $taxExclusive = '';
    public string $taxTotal = '';
    public string $taxInclusive = '';
    public string $payable = '';
    public string $taxTotalAed = '';
    public string $taxInclusiveAed = '';
    /** @var array<int, array{category:string, rate:string, taxable:string, tax:string, exemptionReasonCode:string, exemptionReasonText:string}> */
    public array $vatBreakdown = [];

    /** What the file said the invoice total was, for a warning if it differs. */
    public string $sourceTotal = '';
    /** Map of canonical field key => the user's own column name, so messages can use their words. */
    public array $sourceColumns = [];
    /** First spreadsheet row of this invoice. */
    public int $sourceRow = 0;

    public string $status = self::STATUS_DRAFT;

    /** Values the importer could not read (bad dates, non-numbers): list of [field, row, column, value, problem]. */
    public array $importIssues = [];
    /** Safe changes the enricher made, shown to the user: list of [field, from, to, why]. */
    public array $autoFixes = [];

    public function __construct()
    {
        $this->seller = new Party();
        $this->buyer = new Party();
    }

    public function isCreditNote(): bool
    {
        return $this->typeCode === Codes::TYPE_CREDIT_NOTE;
    }

    public function flag(string $name): bool
    {
        $pos = array_search($name, Codes::FLAG_POSITIONS, true);
        return $pos !== false && strlen($this->transactionFlags) === 8 && $this->transactionFlags[$pos] === '1';
    }

    public function setFlag(string $name, bool $on): void
    {
        $pos = array_search($name, Codes::FLAG_POSITIONS, true);
        if ($pos === false) {
            return;
        }
        $f = preg_match('/^[01]{8}$/', $this->transactionFlags) ? $this->transactionFlags : '00000000';
        $f[$pos] = $on ? '1' : '0';
        $this->transactionFlags = $f;
    }

    public function column(string $field, string $fallback): string
    {
        return $this->sourceColumns[$field] ?? $fallback;
    }

    public function toArray(): array
    {
        $a = get_object_vars($this);
        $a['seller'] = $this->seller->toArray();
        $a['buyer'] = $this->buyer->toArray();
        $a['lines'] = array_map(fn (InvoiceLine $l) => $l->toArray(), $this->lines);
        return $a;
    }

    public static function fromArray(array $a): self
    {
        $i = new self();
        foreach ($a as $k => $v) {
            if (!property_exists($i, $k)) {
                continue;
            }
            switch ($k) {
                case 'seller':
                case 'buyer':
                    $i->$k = Party::fromArray($v ?? []);
                    break;
                case 'lines':
                    $i->lines = array_map(fn ($l) => InvoiceLine::fromArray($l), $v ?? []);
                    break;
                case 'vatBreakdown':
                case 'sourceColumns':
                case 'importIssues':
                case 'autoFixes':
                    $i->$k = (array) $v;
                    break;
                case 'sourceRow':
                    $i->$k = (int) $v;
                    break;
                default:
                    $i->$k = (string) ($v ?? '');
            }
        }
        return $i;
    }
}
