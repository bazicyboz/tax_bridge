<h1>Activity log</h1>
<table class="small">
  <tr><th>When (UTC)</th><th>Document</th><th>What</th><th>Detail</th></tr>
  <?php foreach ($log as $a): ?>
  <tr><td><?= h(str_replace(['T', 'Z'], [' ', ''], $a['at'])) ?></td><td><?= $a['invoice_id'] ? '<a href="/invoice/' . (int) $a['invoice_id'] . '">#' . (int) $a['invoice_id'] . '</a>' : '' ?></td><td><?= h($a['action']) ?></td><td><?= h($a['detail']) ?></td></tr>
  <?php endforeach; ?>
</table>
