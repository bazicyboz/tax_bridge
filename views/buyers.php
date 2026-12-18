<h1>Buyer directory</h1>
<p class="muted">Buyers are saved here as clean invoices come in, so the next file needs fewer fixes. Changing a buyer re-checks every unsent invoice.</p>
<?php if (!$buyers): ?><div class="card muted">No buyers yet. Upload a file and they appear here.</div><?php else: ?>
<table>
  <tr><th>Name</th><th>TRN</th><th>Emirate</th><th>Country</th><th>Peppol address</th><th>Updated (UTC)</th></tr>
  <?php foreach ($buyers as $b): $p = $b['party']; ?>
  <tr><td><a href="/buyers/<?= (int) $b['id'] ?>"><?= h($p->name) ?></a></td><td><?= h($p->trn) ?></td><td><?= h($p->emirate) ?></td><td><?= h($p->countryCode) ?></td>
    <td class="small"><?= h($p->endpointScheme ? $p->endpointScheme . ':' . $p->endpointId : '') ?></td><td class="small muted"><?= h(str_replace(['T', 'Z'], [' ', ''], $b['updated_at'])) ?></td></tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>
