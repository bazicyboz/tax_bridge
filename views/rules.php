<h1>Rules</h1>
<p class="muted">Rule pack <?= h($version) ?>. IBR- IDs are the official PINT AE rules (in our own words); TB- IDs are tax-bridge checks. Arabic text needs review by a native speaker before launch.</p>
<table class="small">
  <tr><th>ID</th><th>Layer</th><th>Severity</th><th>Term</th><th>What it checks</th><th>Message</th></tr>
  <?php foreach ($rules as $r): ?>
  <tr><td><?= h($r['id']) ?></td><td><?= (int) $r['layer'] ?></td><td class="sev-<?= h($r['severity']) ?>"><?= h($r['severity']) ?></td><td><?= h($r['bt']) ?></td><td><?= h($r['cause']) ?></td>
    <td><?= h($r['en']) ?><div class="ar"><?= h($r['ar']) ?></div></td></tr>
  <?php endforeach; ?>
</table>
