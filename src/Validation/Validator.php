<?php

declare(strict_types=1);

namespace TaxBridge\Validation;

use TaxBridge\Domain\Invoice;
use TaxBridge\Domain\InvoiceLine;
use TaxBridge\Import\FieldCatalog;

/**
 * Runs a versioned rule pack against canonical invoices and turns hits into
 * plain-language findings that name the user's own column and row.
 */
final class Validator
{
    private array $pack;

    public function __construct(?string $packFile = null)
    {
        $packFile ??= dirname(__DIR__, 2) . '/rules/pint-ae-1.0.4.php';
        $this->pack = require $packFile;
    }

    public function version(): string
    {
        return $this->pack['version'];
    }

    /** @return array<int, array> rule metadata without the checks, for documentation pages. */
    public function rules(): array
    {
        return array_map(fn ($r) => array_diff_key($r, ['check' => true]), $this->pack['rules']);
    }

    /** @return Finding[] */
    public function validate(Invoice $inv, ?Context $ctx = null): array
    {
        $ctx ??= new Context();
        $findings = [];
        foreach ($this->pack['rules'] as $rule) {
            if (isset($rule['types']) && !in_array($inv->typeCode, $rule['types'], true)) {
                continue;
            }
            $hits = ($rule['check'])($inv, $ctx);
            foreach ($hits as $hit) {
                $findings[] = $this->finding($rule, $inv, (array) $hit);
            }
        }
        return $findings;
    }

    /** Sets $inv->status from findings and returns it. */
    public static function statusFor(array $findings): string
    {
        $sev = array_map(fn (Finding $f) => $f->severity, $findings);
        if (in_array(Finding::BLOCKED, $sev, true)) {
            return Invoice::STATUS_BLOCKED;
        }
        if (in_array(Finding::ERROR, $sev, true)) {
            return Invoice::STATUS_NEEDS_FIXES;
        }
        return Invoice::STATUS_READY;
    }

    private function finding(array $rule, Invoice $inv, array $hit): Finding
    {
        $field = $hit['field'] ?? $rule['field'];
        /** @var InvoiceLine|null $line */
        $line = $hit['line'] ?? null;
        $vars = ($hit['vars'] ?? []) + [
            'value' => (string) ($hit['value'] ?? ''),
            'line' => $line?->id ?? '',
        ];
        $row = (int) ($hit['row'] ?? ($line?->sourceRow ?: $inv->sourceRow));
        $fromProfile = str_starts_with($field, 'seller_');
        $mapped = isset($inv->sourceColumns[$field]);
        $column = $mapped ? $inv->sourceColumns[$field] : '';

        if ($fromProfile) {
            $prefix = 'Company profile: ';
            $prefixAr = 'ملف الشركة: ';
        } elseif ($mapped) {
            $prefix = "Column ‘{$column}’, row {$row}: ";
            $prefixAr = "العمود ‘{$column}’، الصف {$row}: ";
        } elseif ($row > 0) {
            $label = isset(FieldCatalog::FIELDS[$field]) ? FieldCatalog::label($field) : '';
            $prefix = "Row {$row}" . ($label !== '' ? " ({$label})" : '') . ': ';
            $prefixAr = "الصف {$row}: ";
        } else {
            $prefix = $prefixAr = '';
        }

        $cause = $hit['cause'] ?? ($rule['id'] . '|' . $field);
        return new Finding(
            ruleId: $rule['id'],
            severity: $rule['severity'],
            field: $field,
            message: $prefix . $this->fill($rule['en'], $vars),
            messageAr: $prefixAr . $this->fill($rule['ar'], $vars),
            fixHint: $rule['fix'] ?? '',
            businessTerm: $rule['bt'] ?? '',
            lineId: $line?->id ?? '',
            row: $row,
            column: $column,
            cause: $cause,
            causeLabel: $rule['cause'] ?? $rule['id'],
        );
    }

    private function fill(string $tpl, array $vars): string
    {
        return preg_replace_callback('/\{(\w+)\}/', fn ($m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], $tpl) ?? $tpl;
    }
}
