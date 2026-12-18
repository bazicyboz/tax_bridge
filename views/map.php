<?php
/** @var array $batch */ /** @var \TaxBridge\Import\ColumnMapper $mapper */
$headers = $batch['table']['headers'];
$rows = $batch['table']['rows'];
$mapping = $suggestion['mapping'];
$required = ['invoice_number', 'issue_date', 'buyer_name', 'item_name', 'quantity', 'unit_price'];
$mappedFields = array_values($mapping);
$missing = array_diff($required, $mappedFields);
?>
<h1>Match your columns</h1>
<p class="muted"><?= h($batch['filename']) ?> · <?= count($rows) ?> rows<?= $batch['table']['sheet'] ? ' · sheet “' . h($batch['table']['sheet']) . '”' : '' ?> · header on row <?= (int) $batch['table']['headerRow'] ?>.
<?php if ($suggestion['template']): ?> Using your saved layout “<?= h($suggestion['template']) ?>”.<?php elseif ($suggestion['preset']): ?> Looks like a <?= h($presets[$suggestion['preset']]['label']) ?>.<?php endif; ?></p>

<form method="get" class="row card">
  <label style="margin:0">Layout</label>
  <select name="preset" style="width:auto">
    <option value="">Guess from the column names</option>
    <?php foreach ($presets as $k => $p): ?><option value="<?= h($k) ?>" <?= $suggestion['preset'] === $k ? 'selected' : '' ?>><?= h($p['label']) ?></option><?php endforeach; ?>
  </select>
  <button class="secondary">Apply</button>
  <span class="small muted">Seller details are not in this list: they come from your company profile.</span>
</form>

<form method="post">
  <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
  <input type="hidden" name="preset" value="<?= h($suggestion['preset'] ?? '') ?>">
  <?php if ($missing): ?><div class="flash error">Not matched yet: <?= h(implode(', ', array_map([\TaxBridge\Import\FieldCatalog::class, 'label'], $missing))) ?>. You can still continue, and those invoices will show what is missing.</div><?php endif; ?>
  <table>
    <tr><th>Your column</th><th>First values</th><th style="width:320px">Means</th></tr>
    <?php foreach ($headers as $i => $h): ?>
    <tr>
      <td><strong><?= h($h) ?></strong></td>
      <td class="small muted"><?= h(implode(' · ', array_map(fn ($v) => mb_strimwidth((string) $v, 0, 28, '…'), $mapper->samples($rows, $i, 3)))) ?></td>
      <td><select name="map[<?= (int) $i ?>]">
        <option value="">(ignore this column)</option>
        <?php $level = ''; foreach ($fields as $key => [$label, $lvl]): ?>
          <?php if ($lvl !== $level): $level = $lvl; ?><optgroup label="<?= $lvl === 'line' ? 'Line' : 'Invoice and buyer' ?>"><?php endif; ?>
          <option value="<?= h($key) ?>" <?= ($mapping[$i] ?? '') === $key ? 'selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
      </select></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <div class="row card" style="margin-top:14px">
    <div style="flex:1;min-width:220px"><label>Save this layout for next time (optional)</label><input name="save_as" placeholder="e.g. Monthly Zoho export"></div>
    <button>Read invoices and check them</button>
  </div>
</form>
