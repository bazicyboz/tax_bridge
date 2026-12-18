<h1>Readiness check</h1>
<p class="muted">What still stands between this company and its first real e-invoice.</p>
<div class="card">
  <?php foreach ($checks as $c): ?><div style="margin-bottom:8px"><div class="<?= $c['ok'] ? 'check-ok' : 'check-no' ?>"><?= h($c['label']) ?></div><?php if (!$c['ok'] || str_contains($c['hint'], 'Replace')): ?><div class="small muted" style="margin-left:18px"><?= h($c['hint']) ?></div><?php endif; ?></div><?php endforeach; ?>
</div>
<div class="card small">
  <div><strong>Provider:</strong> <?= h($asp) ?></div>
  <div><strong>Final XML check:</strong> <?= h($gate) ?></div>
</div>
