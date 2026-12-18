<?php use TaxBridge\Domain\Codes; /** @var \TaxBridge\Domain\Party $p */ ?>
<p class="small"><a href="/buyers">← Buyer directory</a></p>
<h1><?= h($p->name) ?></h1>
<form method="post" class="card">
  <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
  <div class="grid">
    <?php foreach (['name' => 'Name', 'trn' => 'TRN', 'legalId' => 'Legal registration number', 'legalIdAuthority' => 'Issuing authority', 'street' => 'Street', 'city' => 'City', 'countryCode' => 'Country code', 'email' => 'Email'] as $k => $label): ?>
      <div><label><?= h($label) ?></label><input name="buyer[<?= h($k) ?>]" value="<?= h($p->$k) ?>"></div>
    <?php endforeach; ?>
    <div><label>Registration type</label><select name="buyer[legalIdType]"><option value=""></option><?php foreach (Codes::LEGAL_ID_TYPES as $k => $v): ?><option value="<?= h($k) ?>" <?= $p->legalIdType === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></div>
    <div><label>Emirate</label><select name="buyer[emirate]"><option value=""></option><?php foreach (Codes::EMIRATES as $k => $v): ?><option value="<?= h($k) ?>" <?= $p->emirate === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></div>
  </div>
  <p><button>Save and re-check unsent invoices</button></p>
</form>
