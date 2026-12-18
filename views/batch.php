<?php
use TaxBridge\Validation\Finding;
use TaxBridge\Domain\Invoice;
$counts = [];
$groups = [];
foreach ($rows as $r) {
    $counts[$r['invoice']->status] = ($counts[$r['invoice']->status] ?? 0) + 1;
    foreach ($r['findings'] as $f) {
        /** @var Finding $f */
        $g = &$groups[$f->cause];
        $g['label'] ??= $f->causeLabel;
        $g['severity'] ??= $f->severity;
        $g['rule'] ??= $f->ruleId;
        $g['fix'] ??= $f->fixHint;
        $g['invoices'][$r['id']] = $r['invoice']->number;
        unset($g);
    }
}
uasort($groups, fn ($a, $b) => [$a['severity'] === 'warning', -count($a['invoices'])] <=> [$b['severity'] === 'warning', -count($b['invoices'])]);
$ready = $counts[Invoice::STATUS_READY] ?? 0;
$sentish = array_sum(array_intersect_key($counts, array_flip(['sent', 'accepted', 'delivered'])));
?>
<h1><?= h($batch['filename']) ?></h1>
<p class="muted"><?= count($rows) ?> documents.
<?php foreach ($counts as $st => $n): ?><?= status_badge($st) ?> <?= (int) $n ?> &nbsp;<?php endforeach; ?></p>

<div class="row" style="margin-bottom:14px">
  <form method="post" action="/batch/<?= (int) $batch['id'] ?>/send"><input type="hidden" name="_csrf" value="<?= h($csrf) ?>"><button <?= $ready ? '' : 'disabled' ?>>Send <?= (int) $ready ?> ready to the provider</button></form>
  <?php if ($sentish): ?><form method="post" action="/batch/<?= (int) $batch['id'] ?>/refresh"><input type="hidden" name="_csrf" value="<?= h($csrf) ?>"><button class="secondary">Refresh statuses</button></form><?php endif; ?>
  <a class="btn secondary" href="/batch/<?= (int) $batch['id'] ?>/export">Download XML (zip)</a>
  <a class="btn secondary" href="/batch/<?= (int) $batch['id'] ?>/map">Change column matching</a>
</div>

<?php if ($groups): ?>
<h2>Problems by cause</h2>
<p class="small muted">Fixing a cause once (for example a buyer's emirate in the buyer directory) clears it on every invoice that has it.</p>
<table>
  <tr><th>Cause</th><th>Invoices</th><th>How to fix</th></tr>
  <?php foreach ($groups as $g): ?>
  <tr>
    <td><span class="sev-<?= h($g['severity']) ?>"><?= $g['severity'] === 'warning' ? 'Check' : ($g['severity'] === 'blocked' ? 'Not supported' : 'Error') ?></span> <?= h($g['label']) ?> <span class="small muted"><?= h($g['rule']) ?></span></td>
    <td><?php $i = 0; foreach ($g['invoices'] as $id => $num): if ($i++ === 8) { echo '<span class="muted">+' . (count($g['invoices']) - 8) . ' more</span>'; break; } ?><a href="/invoice/<?= (int) $id ?>"><?= h($num) ?></a> <?php endforeach; ?></td>
    <td class="small"><?= h($g['fix']) ?></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>

<h2>Documents</h2>
<table>
  <tr><th>Number</th><th>Type</th><th>Date</th><th>Buyer</th><th class="num">Excl. VAT</th><th class="num">VAT</th><th class="num">Total</th><th>Status</th><th>Problems</th></tr>
  <?php foreach ($rows as $r): $inv = $r['invoice'];
      $e = count(array_filter($r['findings'], fn ($f) => $f->severity !== 'warning'));
      $w = count($r['findings']) - $e; ?>
  <tr>
    <td><a href="/invoice/<?= (int) $r['id'] ?>"><?= h($inv->number ?: '(no number)') ?></a></td>
    <td class="small"><?= $inv->isCreditNote() ? 'Credit note' : 'Invoice' ?></td>
    <td class="small"><?= h($inv->issueDate) ?></td>
    <td><?= h($inv->buyer->name) ?></td>
    <td class="num"><?= h($inv->currency) ?> <?= money($inv->taxExclusive) ?></td>
    <td class="num"><?= money($inv->taxTotal) ?></td>
    <td class="num"><?= money($inv->taxInclusive) ?></td>
    <td><?= status_badge($inv->status) ?></td>
    <td class="small"><?= $e ? "<span class=\"sev-error\">$e to fix</span> " : '' ?><?= $w ? "<span class=\"sev-warning\">$w to check</span>" : '' ?></td>
  </tr>
  <?php endforeach; ?>
</table>
