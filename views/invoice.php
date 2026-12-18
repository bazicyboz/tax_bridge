<?php
use TaxBridge\Domain\Codes;
use TaxBridge\Domain\Invoice;
use TaxBridge\Validation\Finding;
/** @var Invoice $inv */ /** @var array $row */
$sent = $row['submission_id'] !== null;
$editable = !$sent || $inv->status === Invoice::STATUS_REJECTED;
$fieldMap = [
    'invoice_number' => 'number', 'issue_date' => 'issueDate', 'due_date' => 'dueDate', 'currency' => 'currency', 'exchange_rate' => 'exchangeRate',
    'payment_means' => 'paymentMeansCode', 'transaction_flags' => 'transactionFlags', 'free_zone' => 'transactionFlags', 'export' => 'transactionFlags',
    'preceding_invoice' => 'precedingInvoiceNumber', 'preceding_invoice_date' => 'precedingInvoiceDate', 'credit_reason_code' => 'creditReasonCode',
    'credit_reason_text' => 'creditReasonText', 'buyer_reference' => 'buyerReference', 'purchase_order' => 'purchaseOrder', 'invoice_type' => 'typeCode',
    'buyer_name' => 'buyer.name', 'buyer_trn' => 'buyer.trn', 'buyer_street' => 'buyer.street', 'buyer_city' => 'buyer.city', 'buyer_emirate' => 'buyer.emirate',
    'buyer_country' => 'buyer.countryCode', 'buyer_legal_id' => 'buyer.legalId', 'buyer_legal_id_type' => 'buyer.legalIdType', 'buyer_endpoint' => 'buyer.endpointId',
    'buyer_email' => 'buyer.email',
    'item_name' => 'itemName', 'description' => 'description', 'quantity' => 'quantity', 'unit' => 'unitCode', 'unit_price' => 'price',
    'line_discount' => 'allowance', 'line_charge' => 'charge', 'line_net' => 'price', 'vat_category' => 'vatCategory', 'vat_rate' => 'vatRate',
    'vat_amount' => 'vatRate', 'exemption_code' => 'exemptionReasonCode', 'exemption_text' => 'exemptionReasonText',
];
$bad = [];
foreach ($row['findings'] as $f) {
    if ($f->severity === Finding::WARNING) { continue; }
    $k = $fieldMap[$f->field] ?? $f->field;
    $bad[$f->lineId !== '' ? "line{$f->lineId}.$k" : $k] = true;
}
$cls = fn (string $k) => isset($bad[$k]) ? ' class="field-err"' : '';
$errors = array_filter($row['findings'], fn ($f) => $f->severity !== Finding::WARNING);
$warnings = array_filter($row['findings'], fn ($f) => $f->severity === Finding::WARNING);
$sel = function (string $name, array $options, string $value, bool $blank = true) {
    $o = $blank ? '<option value=""></option>' : '';
    if ($value !== '' && !isset($options[$value])) { $o .= '<option value="' . h($value) . '" selected>' . h($value) . ' (not recognised)</option>'; }
    foreach ($options as $k => $v) { $o .= '<option value="' . h($k) . '"' . ((string) $k === $value ? ' selected' : '') . '>' . h($k . ' · ' . $v) . '</option>'; }
    return '<select name="' . h($name) . '">' . $o . '</select>';
};
?>
<p class="small"><?php if ($row['batch_id']): ?><a href="/batch/<?= (int) $row['batch_id'] ?>">← Back to the upload</a><?php else: ?><a href="/">← Uploads</a><?php endif; ?></p>
<h1><?= $inv->isCreditNote() ? 'Credit note' : 'Invoice' ?> <?= h($inv->number ?: '(no number)') ?> <?= status_badge($inv->status) ?></h1>
<p class="muted"><?= h($inv->buyer->name) ?> · <?= h($inv->issueDate) ?> · <?= h($inv->currency) ?> <?= money($inv->taxInclusive) ?> incl. VAT
<?php if ($inv->currency !== 'AED' && $inv->taxInclusiveAed !== ''): ?> (AED <?= money($inv->taxInclusiveAed) ?>)<?php endif; ?></p>

<div class="row" style="margin-bottom:14px">
  <?php if ($inv->status === Invoice::STATUS_READY && (!$sent || $inv->status === Invoice::STATUS_REJECTED)): ?>
    <form method="post" action="/invoice/<?= (int) $row['id'] ?>/send"><input type="hidden" name="_csrf" value="<?= h($csrf) ?>"><button>Send to the provider</button></form>
  <?php endif; ?>
  <?php if ($sent): ?>
    <form method="post" action="/invoice/<?= (int) $row['id'] ?>/refresh"><input type="hidden" name="_csrf" value="<?= h($csrf) ?>"><button class="secondary">Refresh status</button></form>
    <?php if (!$inv->isCreditNote()): ?>
    <form method="post" action="/invoice/<?= (int) $row['id'] ?>/credit-note"><input type="hidden" name="_csrf" value="<?= h($csrf) ?>"><button class="secondary">Start a credit note</button></form>
    <?php endif; ?>
  <?php endif; ?>
  <?php if (!$errors): ?><a class="btn secondary" href="/invoice/<?= (int) $row['id'] ?>/xml?download=1">Download XML</a><?php endif; ?>
</div>

<?php if ($errors || $warnings): ?>
<div class="card">
  <h2 style="margin-top:0"><?= $errors ? count($errors) . ' to fix' : 'Nothing to fix' ?><?= $warnings ? ', ' . count($warnings) . ' to check' : '' ?></h2>
  <?php foreach (array_merge($errors, $warnings) as $f): ?>
  <div style="margin-bottom:10px">
    <div><span class="sev-<?= h($f->severity) ?>"><?= $f->severity === 'warning' ? 'Check' : ($f->severity === 'blocked' ? 'Not supported yet' : 'Fix') ?>:</span> <?= h($f->message) ?></div>
    <div class="ar small"><?= h($f->messageAr) ?></div>
    <div class="small muted"><?= h($f->fixHint) ?> <span title="Rule ID<?= $f->businessTerm ? ', business term ' . h($f->businessTerm) : '' ?>">[<?= h($f->ruleId) ?><?= $f->businessTerm ? ' · ' . h($f->businessTerm) : '' ?>]</span></div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($events): ?>
<div class="card">
  <h2 style="margin-top:0">Status</h2>
  <table>
    <tr><th>When (UTC)</th><th>Status</th><th>From</th><th>Detail</th></tr>
    <?php foreach ($events as $e): ?>
    <tr><td class="small"><?= h(substr(str_replace('T', ' ', $e['at']), 0, 19)) ?></td><td><?= status_badge($e['state']) ?></td>
      <td class="small"><?= h(['partner' => 'Your provider', 'buyer_asp' => "Buyer's provider", 'fta' => 'FTA'][$e['source']] ?? $e['source']) ?></td>
      <td class="small"><?= h($e['detail']) ?>
        <?php foreach ($e['errors'] as $err): $rid = preg_replace('/^PINT-AE:/', '', $err['code']); ?>
          <div class="sev-error"><?= h($err['code']) ?>: <?= h($err['message']) ?></div>
          <?php if (isset($rules[$rid])): ?><div>In tax-bridge terms: <?= h($rules[$rid]['cause']) ?>. <?= h($rules[$rid]['fix']) ?></div><?php endif; ?>
        <?php endforeach; ?></td></tr>
    <?php endforeach; ?>
  </table>
  <?php if ($inv->status === Invoice::STATUS_REJECTED): ?><p class="small">Fix the problem below and send again. The corrected invoice keeps its number and gets a new provider reference.</p><?php endif; ?>
</div>
<?php endif; ?>

<form method="post" class="card">
  <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
  <h2 style="margin-top:0">Invoice</h2>
  <fieldset <?= $editable ? '' : 'disabled' ?> style="border:0;padding:0;margin:0">
  <div class="grid">
    <div<?= $cls('number') ?>><label>Number</label><input name="inv[number]" value="<?= h($inv->number) ?>"></div>
    <div<?= $cls('typeCode') ?>><label>Type</label><?= $sel('inv[typeCode]', [Codes::TYPE_TAX_INVOICE => 'Tax invoice', Codes::TYPE_CREDIT_NOTE => 'Credit note', Codes::TYPE_OUT_OF_SCOPE => 'Commercial invoice (out of scope)'], $inv->typeCode, false) ?></div>
    <div<?= $cls('issueDate') ?>><label>Date</label><input type="date" name="inv[issueDate]" value="<?= h($inv->issueDate) ?>"></div>
    <div<?= $cls('dueDate') ?>><label>Due date</label><input type="date" name="inv[dueDate]" value="<?= h($inv->dueDate) ?>"></div>
    <div<?= $cls('currency') ?>><label>Currency</label><input name="inv[currency]" value="<?= h($inv->currency) ?>" maxlength="3"></div>
    <div<?= $cls('exchangeRate') ?>><label>Exchange rate to AED</label><input name="inv[exchangeRate]" value="<?= h($inv->exchangeRate) ?>" placeholder="only for foreign currency"></div>
    <div<?= $cls('paymentMeansCode') ?>><label>Payment means</label><?= $sel('inv[paymentMeansCode]', Codes::PAYMENT_MEANS, $inv->paymentMeansCode) ?></div>
    <div><label>Purchase order</label><input name="inv[purchaseOrder]" value="<?= h($inv->purchaseOrder) ?>"></div>
  </div>
  <div<?= $cls('transactionFlags') ?> style="margin-top:10px"><label>Transaction type</label>
    <input type="hidden" name="inv[flags_present]" value="1">
    <div class="row small"><?php foreach (Codes::FLAG_LABELS as $k => $label): ?><label style="color:var(--ink);margin:0"><input type="checkbox" name="inv[flags][<?= h($k) ?>]" value="1" <?= $inv->flag($k) ? 'checked' : '' ?>> <?= h($label) ?><?= in_array($k, Codes::UNSUPPORTED_FLAGS, true) ? ' <span class="muted">(not supported yet)</span>' : '' ?></label><?php endforeach; ?></div>
  </div>
  <?php if ($inv->isCreditNote()): ?>
  <h3>Credit note</h3>
  <div class="grid">
    <div<?= $cls('precedingInvoiceNumber') ?>><label>Original invoice number</label><input name="inv[precedingInvoiceNumber]" value="<?= h($inv->precedingInvoiceNumber) ?>"></div>
    <div<?= $cls('precedingInvoiceDate') ?>><label>Original invoice date</label><input type="date" name="inv[precedingInvoiceDate]" value="<?= h($inv->precedingInvoiceDate) ?>"></div>
    <div<?= $cls('creditReasonCode') ?>><label>Reason code</label><input name="inv[creditReasonCode]" value="<?= h($inv->creditReasonCode) ?>" placeholder="e.g. VD"></div>
    <div<?= $cls('creditReasonText') ?>><label>Reason</label><input name="inv[creditReasonText]" value="<?= h($inv->creditReasonText) ?>"></div>
  </div>
  <?php endif; ?>

  <h3>Buyer <?php if ($directoryBuyer): ?><span class="small muted">(saved in the directory)</span><?php endif; ?></h3>
  <div class="grid">
    <div<?= $cls('buyer.name') ?>><label>Name</label><input name="inv[buyer][name]" value="<?= h($inv->buyer->name) ?>"></div>
    <div<?= $cls('buyer.trn') ?>><label>TRN</label><input name="inv[buyer][trn]" value="<?= h($inv->buyer->trn) ?>"></div>
    <div<?= $cls('buyer.legalId') ?>><label>Legal registration number</label><input name="inv[buyer][legalId]" value="<?= h($inv->buyer->legalId) ?>"></div>
    <div<?= $cls('buyer.legalIdType') ?>><label>Registration type</label><?= $sel('inv[buyer][legalIdType]', Codes::LEGAL_ID_TYPES, $inv->buyer->legalIdType) ?></div>
    <div<?= $cls('buyer.street') ?>><label>Street</label><input name="inv[buyer][street]" value="<?= h($inv->buyer->street) ?>"></div>
    <div<?= $cls('buyer.city') ?>><label>City</label><input name="inv[buyer][city]" value="<?= h($inv->buyer->city) ?>"></div>
    <div<?= $cls('buyer.emirate') ?>><label>Emirate</label><?= $sel('inv[buyer][emirate]', Codes::EMIRATES, $inv->buyer->emirate) ?></div>
    <div<?= $cls('buyer.countryCode') ?>><label>Country code</label><input name="inv[buyer][countryCode]" value="<?= h($inv->buyer->countryCode) ?>" maxlength="2"></div>
    <div<?= $cls('buyer.endpointId') ?>><label>Peppol address</label><input value="<?= h($inv->buyer->endpointScheme . ':' . $inv->buyer->endpointId) ?>" disabled title="Built from the TRN and transaction type"></div>
  </div>
  <label style="color:var(--ink);margin-top:8px"><input type="checkbox" name="save_buyer" value="1"> Save these buyer details in the directory for future invoices</label>

  <h3>Lines</h3>
  <table class="small">
    <tr><th>#</th><th>Item</th><th>Qty</th><th>Unit</th><th>Price</th><th>Discount</th><th>VAT</th><th>Rate %</th><th>Exemption code / reason</th><th class="num">Net</th><th class="num">VAT</th></tr>
    <?php foreach ($inv->lines as $i => $l): $p = "line{$l->id}."; ?>
    <tr>
      <td><?= h($l->id) ?></td>
      <td<?= $cls($p . 'itemName') ?>><input name="inv[lines][<?= $i ?>][itemName]" value="<?= h($l->itemName) ?>"><input name="inv[lines][<?= $i ?>][description]" value="<?= h($l->description) ?>" placeholder="description" style="margin-top:3px"></td>
      <td<?= $cls($p . 'quantity') ?> style="width:70px"><input name="inv[lines][<?= $i ?>][quantity]" value="<?= h($l->quantity) ?>"></td>
      <td<?= $cls($p . 'unitCode') ?> style="width:70px"><input name="inv[lines][<?= $i ?>][unitCode]" value="<?= h($l->unitCode) ?>"></td>
      <td<?= $cls($p . 'price') ?> style="width:95px"><input name="inv[lines][<?= $i ?>][price]" value="<?= h($l->price) ?>"></td>
      <td<?= $cls($p . 'allowance') ?> style="width:80px"><input name="inv[lines][<?= $i ?>][allowance]" value="<?= h($l->allowance) ?>"></td>
      <td<?= $cls($p . 'vatCategory') ?> style="width:120px"><?= $sel("inv[lines][$i][vatCategory]", Codes::VAT_CATEGORIES, $l->vatCategory) ?></td>
      <td<?= $cls($p . 'vatRate') ?> style="width:65px"><input name="inv[lines][<?= $i ?>][vatRate]" value="<?= h($l->vatRate) ?>"></td>
      <td<?= $cls($p . 'exemptionReasonCode') ?>><input name="inv[lines][<?= $i ?>][exemptionReasonCode]" value="<?= h($l->exemptionReasonCode) ?>" placeholder="code"><input name="inv[lines][<?= $i ?>][exemptionReasonText]" value="<?= h($l->exemptionReasonText) ?>" placeholder="reason" style="margin-top:3px"></td>
      <td class="num"><?= money($l->netAmount) ?><?php if ($l->sourceNetAmount !== '' && !\TaxBridge\Support\Dec::eq($l->sourceNetAmount, $l->netAmount)): ?><div class="sev-error">file: <?= money($l->sourceNetAmount) ?></div><label class="small" style="color:var(--ink)"><input type="checkbox" name="inv[lines][<?= $i ?>][acceptCalculated]" value="1"> use <?= money($l->netAmount) ?></label><?php endif; ?></td>
      <td class="num"><?= money($l->vatAmount) ?></td>
    </tr>
    <?php endforeach; ?>
    <tr><td colspan="9" class="num"><strong>Totals</strong> (<?= h($inv->currency) ?>)</td><td class="num"><strong><?= money($inv->taxExclusive) ?></strong></td><td class="num"><strong><?= money($inv->taxTotal) ?></strong></td></tr>
  </table>
  <p class="small muted">tax-bridge works out line amounts, VAT and totals itself from quantity, price and rate. Figures from your file are only compared, never copied.</p>
  <?php if ($editable): ?><p><button>Save and check again</button></p><?php else: ?><p class="small muted">This document has been sent, so it can't be changed. To correct it, start a credit note.</p><?php endif; ?>
  </fieldset>
</form>

<?php if ($editable && $inv->buyer->name !== ''): ?>
<form method="post" action="/invoice/<?= (int) $row['id'] ?>/apply-buyer" class="card row">
  <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
  <span>Fixed this buyer's details? Copy them to every other unsent invoice for <?= h($inv->buyer->name) ?> and save them in the directory.</span>
  <button class="secondary">Apply to all invoices for this buyer</button>
</form>
<?php endif; ?>

<?php if ($inv->autoFixes): ?>
<div class="card"><h2 style="margin-top:0">Filled in or tidied by tax-bridge</h2>
<p class="small muted">Only safe changes are made automatically. Amounts and VAT categories are never changed for you.</p>
<table class="small"><tr><th>Field</th><th>Was</th><th>Now</th><th>Why</th></tr>
<?php foreach ($inv->autoFixes as $x): ?><tr><td><?= h(\TaxBridge\Import\FieldCatalog::FIELDS[$x['field']][0] ?? $x['field']) ?></td><td><?= h($x['from'] === '' ? '(empty)' : $x['from']) ?></td><td><?= h($x['to']) ?></td><td><?= h($x['why']) ?></td></tr><?php endforeach; ?>
</table></div>
<?php endif; ?>

<details class="card"><summary>XML preview (PINT AE)</summary><pre class="xml"><?= h($xml) ?></pre></details>
<?php if ($audit): ?>
<details class="card"><summary>Activity on this document</summary><table class="small">
<?php foreach ($audit as $a): ?><tr><td><?= h(str_replace(['T', 'Z'], [' ', ''], $a['at'])) ?></td><td><?= h($a['action']) ?></td><td><?= h($a['detail']) ?></td></tr><?php endforeach; ?>
</table></details>
<?php endif; ?>
