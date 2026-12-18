# tax-bridge prototype

tax-bridge turns the invoice exports that UAE businesses already have (CSV or Excel from Zoho Books, Xero, TallyPrime or anything else) into UAE e-invoices in the Peppol PINT AE format. It checks every invoice against the UAE rules before anything leaves, explains each problem in the user's own column names (English and Arabic), and hands clean invoices to the partner Accredited Service Provider (ASP).

This is a working prototype of the core flow. It runs on your own machine with a pretend provider: **nothing is sent to any ASP, to Peppol or to the FTA.**

## Run it

You need PHP 8.2 or newer with the `pdo_sqlite`, `dom`, `xml`, `zip`, `gd`, `mbstring`, `fileinfo` and `iconv` extensions (`composer check-platform-reqs` lists them), and Composer.

```bash
composer install
php -S localhost:8080 -t public
```

Open http://localhost:8080. Then:

1. Press **Use the sample company** (or fill in your own company profile).
2. Press **Sample with mistakes** to upload `samples/invoices-invalid.csv`, then **Read invoices and check them**.
3. The upload page groups the problems by cause. Open an invoice, fix the highlighted fields, and press **Save and check again**.
4. Press **Send … ready to the provider**, then **Refresh statuses** a few times to watch an invoice go Sent → Accepted → Delivered → Reported to FTA.
5. On a sent invoice, press **Start a credit note**.

Data is kept in `data/tax-bridge.sqlite`. Delete the `data/` folder to start again. Set `TAX_BRIDGE_DATA=/some/dir` to keep it elsewhere.

Run the tests:

```bash
composer test          # or vendor/bin/phpunit
```

Check a file from the command line, without the web screens:

```bash
bin/tax-bridge check samples/invoices-invalid.csv
bin/tax-bridge check samples/zoho-books-export.xlsx --xml-dir=out
bin/tax-bridge check myfile.xlsx --company=my-company.json --preset=xero --json
```

The exit code is 0 when every invoice is ready and 1 when some need fixes.

## Why plain PHP and not Laravel

The brief asked for Laravel if Composer could install it cleanly. `composer create-project laravel/laravel` did not finish in the build environment, so the prototype is plain PHP 8 with three well-known Composer packages:

- `phpoffice/phpspreadsheet` reads Excel and OpenDocument files.
- `brick/math` does exact decimal money arithmetic (no floating-point rounding errors).
- `phpunit/phpunit` runs the tests (development only).

The target for the real product is Laravel plus a separate validator service for the official rule file. The prototype is built to port: everything that matters is in framework-free classes under `src/`, and `TaxBridge\App\Workflow` holds the whole flow. A Laravel port keeps `src/` and replaces `public/index.php` (routing), `views/` (Blade templates) and `src/Storage/Store.php` (Eloquent).

## How it is put together

```
src/Import       TableReader (CSV/Excel, header-row detection, encodings), ColumnMapper (auto-matching and
                 Zoho/Xero/Tally presets), InvoiceAssembler (rows -> invoices, dates and numbers read safely)
src/Enrich       Enricher: seller from the company profile, buyer from the directory, codes and defaults,
                 Peppol addresses, and all amounts, VAT and totals worked out from quantity x price x rate
src/Validation   Validator runs the rule pack; Finding is one message (English + Arabic + how to fix)
rules/           pint-ae-1.0.4.php: 53 rules as data, versioned, in 5 layers
src/Xml          UblWriter (PINT AE UBL invoice and credit note), XmlGate interface, StructuralGate
src/Provider     AspAdapter interface, MockAspAdapter
src/Storage      Store (SQLite): company, buyer directory, saved column layouts, uploads, invoices, status, activity log
src/App          Workflow: upload -> match -> assemble -> enrich -> validate -> fix -> XML -> final check -> send -> status
public/, views/  The web screens
bin/tax-bridge   Command line checker
bootstrap.php    The one place that picks the provider and the final XML check
```

The rule layers follow the MVP spec: 1 required fields and readable values, 2 identities (TRN, Peppol addresses, legal IDs), 3 tax logic (VAT categories and rates, exemptions, reverse charge, credit notes, transaction types), 4 arithmetic (file figures compared with tax-bridge's own), 5 warnings (duplicates, odd dates, buyer not on Peppol). Then the generated XML goes through a final check before it can be sent.

Rule IDs that start with `IBR-` are the official PINT AE rules, in our own words. IDs that start with `TB-` are tax-bridge's own checks.

## What works

- Upload CSV, XLSX, XLS or ODS. The reader finds the header row under title rows, handles byte-order marks, semicolons, UTF-16 and Arabic text, and accepts one row per invoice or one row per line.
- Column matching that guesses from column names and sample values, recognises Zoho Books, Xero and TallyPrime exports, and remembers a layout you save.
- Safe auto-fixes that are always shown: emirate names to codes, country names to codes, unit names to codes, missing due date from your payment terms, buyer details from the directory. Amounts, rates and VAT categories are never changed for you.
- 53 checks, with every message naming your column and row, a fix hint, and an Arabic version.
- Problems grouped by cause across a whole upload, a fix form with the problem fields highlighted, and "apply this buyer's details to all their invoices".
- A buyer directory that learns from clean invoices and re-checks unsent invoices when you edit it.
- PINT AE XML for tax invoices and credit notes, including the UAE-specific parts: transaction type flags, the AED totals for foreign-currency invoices, the per-line AED amounts, and the fixed FTA addresses for buyers not on Peppol, exports and deemed supplies.
- Sending to the provider behind an interface, a status timeline, rejection handling (fix and send again), credit notes from sent invoices, duplicate-number warnings, a zip export of XML plus an index CSV, a readiness check and an activity log.
- Sent invoices are locked. Corrections go through a credit note.

## What is stubbed or assumed

**Stubbed:**

- **The provider.** `MockAspAdapter` pretends to be the partner ASP. Each status refresh moves an invoice one step, and any invoice number containing `REJECT` is rejected by the "buyer's provider" to show that path. The Peppol lookup answers from `samples/mock-peppol-directory.json`. A real partner needs a new class that implements `AspAdapter` (submit, fetch status, look up a participant), wired in `bootstrap.php`.
- **The official schematron.** The final XML check is `StructuralGate`. It checks that the XML is well formed, that required elements are present and that totals add up. It is not the official PINT AE schematron. The official files could not be downloaded from the build environment. They most likely need an XSLT 2.0 engine (Saxon or ph-schematron) that PHP's built-in XSLT cannot run, which fits the plan for a separate validator service. Wire it in by implementing `XmlGate` (for example, an HTTP call to that service) and swapping it in `bootstrap.php`. Until then, treat the prototype's XML as unproven against the official rules.

**Not confirmed against the official sources** (marked `ASSUMPTION` in the code):

- Exemption reason codes. The AE exempt code list was not available. The sample codes (`VATEX-AE-RESIDENTIAL`, `VATEX-AE-EDUCATION`) are placeholders.
- Credit note reason codes. Only `VD` (volume discount) is confirmed. The reason is written in `DiscrepancyResponse`.
- The order of the 8 transaction-type flags. It was taken from the rules document.
- The exchange rate goes in UBL `TaxExchangeRate`. A zero price discount is always written, so the gross price is present.
- Preset column names for Zoho Books, Xero and TallyPrime. These are typical exports and need checking against real customer files.
- The `CustomizationID` and `ProfileID` values. They come from a third-party example, not the official specification.

**Other notes:**

- The Arabic messages are a first draft and need a native speaker's review.
- Not supported, as the spec decided: margin scheme, summary, continuous supply, disclosed agent and e-commerce invoices (shown as "Not supported yet", never sent), "standard rate additional VAT", Zoho or Xero API connections, received invoices, and user accounts or logins. The prototype has no sign-in and is meant to run locally only.

## Samples

- `samples/company.json`: a made-up seller profile.
- `samples/invoices-valid.csv`: four documents that pass. They cover multi-line invoices, a line discount, mixed standard and exempt lines, a USD invoice and a credit note.
- `samples/invoices-invalid.csv`: five invoices, each with a common mistake. The mistakes are a short TRN, a missing emirate, a 5.5% rate, an exempt line with no reason code, reverse charge with no buyer TRN, and a line amount that does not match quantity × price.
- `samples/zoho-books-export.xlsx`: a Zoho-style Excel export with a title row, percentage cells, Excel dates and an Arabic buyer name.

All names, TRNs and addresses in the samples are made up.
