<?php use TaxBridge\Domain\Codes; /** @var \TaxBridge\Domain\Company $company */ ?>
<h1>Company profile</h1>
<p class="muted">These details go on every invoice as the seller. Your Peppol address is built from your TRN<?= $company->trn !== '' ? ': <strong>' . h($company->peppolEndpoint()) . '</strong>' : '' ?>.</p>
<form method="post" class="card">
  <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
  <div class="grid">
    <div><label>Legal name (as on the trade licence)</label><input name="company[legalName]" value="<?= h($company->legalName) ?>"></div>
    <div><label>TRN (15 digits)</label><input name="company[trn]" value="<?= h($company->trn) ?>" inputmode="numeric"></div>
    <div><label>Legal registration number</label><input name="company[tradeLicence]" value="<?= h($company->tradeLicence) ?>"></div>
    <div><label>Registration type</label><select name="company[legalIdType]"><?php foreach (Codes::LEGAL_ID_TYPES as $k => $v): ?><option value="<?= h($k) ?>" <?= $company->legalIdType === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></div>
    <div><label>Issuing authority</label><input name="company[legalIdAuthority]" value="<?= h($company->legalIdAuthority) ?>" placeholder="e.g. Dubai DET"></div>
    <div><label>Street address</label><input name="company[street]" value="<?= h($company->street) ?>"></div>
    <div><label>City</label><input name="company[city]" value="<?= h($company->city) ?>"></div>
    <div><label>Emirate</label><select name="company[emirate]"><option value=""></option><?php foreach (Codes::EMIRATES as $k => $v): ?><option value="<?= h($k) ?>" <?= $company->emirate === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></div>
    <div><label>Email for invoices</label><input name="company[email]" value="<?= h($company->email) ?>"></div>
    <div><label>Default payment means</label><select name="company[defaultPaymentMeans]"><?php foreach (Codes::PAYMENT_MEANS as $k => $v): ?><option value="<?= h($k) ?>" <?= $company->defaultPaymentMeans === (string) $k ? 'selected' : '' ?>><?= h("$k $v") ?></option><?php endforeach; ?></select></div>
    <div><label>Default payment terms (days)</label><input name="company[defaultPaymentTermsDays]" value="<?= h($company->defaultPaymentTermsDays) ?>"></div>
    <div><label>&nbsp;</label><label style="color:var(--ink)"><input type="checkbox" name="company[freeZone]" value="1" <?= $company->freeZone ? 'checked' : '' ?>> We are in a Free Zone</label></div>
  </div>
  <input type="hidden" name="company[countryCode]" value="AE">
  <p><button>Save</button></p>
</form>
