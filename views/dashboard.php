<?php /** @var \TaxBridge\Domain\Company $company */ ?>
<h1>Uploads</h1>
<?php if (!$company->isComplete()): ?>
<div class="card" style="border-color:#e3b341">
  <strong>Start with your company profile.</strong> Your TRN, trade licence and address go on every invoice, so tax-bridge needs them first.
  <div class="row" style="margin-top:10px">
    <a class="btn" href="/company">Fill in the company profile</a>
    <form method="post" action="/company/sample"><input type="hidden" name="_csrf" value="<?= h($csrf) ?>"><button class="secondary">Use the sample company</button></form>
  </div>
</div>
<?php endif; ?>
<div class="card">
  <h2 style="margin-top:0">Upload an invoice export</h2>
  <p class="muted small">CSV or Excel (.xlsx, .xls, .ods). One row per invoice or one row per line both work. Exports from Zoho Books, Xero and TallyPrime are recognised.</p>
  <form method="post" action="/upload" enctype="multipart/form-data" class="row">
    <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
    <input type="file" name="file" accept=".csv,.txt,.xlsx,.xls,.ods" required>
    <button>Upload</button>
  </form>
  <form method="post" action="/upload-sample" class="row" style="margin-top:10px">
    <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
    <span class="small muted">Or try a sample:</span>
    <button class="secondary" name="which" value="valid">Clean sample</button>
    <button class="secondary" name="which" value="invalid">Sample with mistakes</button>
  </form>
</div>

<?php if ($batches): ?>
<table>
  <tr><th>#</th><th>File</th><th>Uploaded (UTC)</th><th>Invoices</th></tr>
  <?php foreach ($batches as $b): ?>
  <tr>
    <td><?= (int) $b['id'] ?></td>
    <td><a href="/batch/<?= (int) $b['id'] ?>"><?= h($b['filename']) ?></a></td>
    <td class="small muted"><?= h(str_replace(['T', 'Z'], [' ', ''], $b['created_at'])) ?></td>
    <td><?php if (!$b['counts']): ?><a href="/batch/<?= (int) $b['id'] ?>/map">Match columns</a><?php endif; ?>
      <?php foreach ($b['counts'] as $st => $n): ?><?= status_badge($st) ?> <?= (int) $n ?> &nbsp;<?php endforeach; ?></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>

<?php if ($loose): ?>
<h2>Credit notes started from sent invoices</h2>
<table><tr><th>Number</th><th>Buyer</th><th>Status</th></tr>
<?php foreach ($loose as $r): ?>
<tr><td><a href="/invoice/<?= $r['id'] ?>"><?= h($r['invoice']->number) ?></a></td><td><?= h($r['invoice']->buyer->name) ?></td><td><?= status_badge($r['invoice']->status) ?></td></tr>
<?php endforeach; ?></table>
<?php endif; ?>

<h2>Readiness</h2>
<div class="card">
<?php foreach ($readiness as $c): ?><div class="<?= $c['ok'] ? 'check-ok' : 'check-no' ?>"><?= h($c['label']) ?></div><?php endforeach; ?>
<p class="small"><a href="/readiness">Details</a></p>
</div>
