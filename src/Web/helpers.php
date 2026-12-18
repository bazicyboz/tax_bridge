<?php

declare(strict_types=1);

/** Escape for HTML. Used by every view. */
function h(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Money for display: 1234.5 -> 1,234.50 */
function money(?string $v): string
{
    return \TaxBridge\Support\Dec::fmt($v);
}

function status_badge(string $status): string
{
    $label = \TaxBridge\Domain\Invoice::STATUS_LABELS[$status] ?? $status;
    return '<span class="badge st-' . h($status) . '">' . h($label) . '</span>';
}
