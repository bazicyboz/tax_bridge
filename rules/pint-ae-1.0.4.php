<?php

declare(strict_types=1);

/**
 * tax-bridge rule pack for Peppol PINT AE v1.0.4 (released 2 June 2026) and the
 * Ministry of Finance mandatory fields V1.1 (28 October 2026).
 *
 * Each rule is data: id, layer, severity, the business term and field it is about,
 * which document types it applies to, a message and fix hint in English and Arabic,
 * and a check. A check returns a list of hits; each hit may carry 'line' (an
 * InvoiceLine), 'value' and 'vars' used in the message.
 *
 * IDs that start with IBR- or ALIGNED- are the official PINT AE rule IDs this rule
 * implements (our own wording). IDs that start with TB- are tax-bridge checks that
 * go beyond the official rules (mostly warnings), or that cover a mandatory field.
 *
 * Arabic text is a first draft and needs review by a native speaker before launch.
 */

use TaxBridge\Domain\Codes;
use TaxBridge\Domain\Invoice;
use TaxBridge\Domain\InvoiceLine;
use TaxBridge\Support\Dec;
use TaxBridge\Validation\Context;

$hit = static fn (array $extra = []): array => $extra;
$isDate = static fn (string $d): bool => (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
$trnOk = static fn (string $t): bool => (bool) preg_match('/^1\d{12}03$/', $t);
$isAE = static fn (string $country): bool => $country === '' || $country === 'AE';
$lines = static function (Invoice $i, callable $f): array {
    $out = [];
    foreach ($i->lines as $l) {
        $r = $f($l);
        if ($r !== null && $r !== false) {
            $out[] = ['line' => $l] + (is_array($r) ? $r : []);
        }
    }
    return $out;
};

return [
    'version' => 'pint-ae-1.0.4+mof-fields-1.1',
    'rules' => [

        // ---------------------------------------------------------------- Layer 1: presence and format

        [
            'id' => 'TB-IMP-001', 'layer' => 1, 'severity' => 'error', 'bt' => '', 'field' => '*',
            'cause' => 'Values that could not be read',
            'en' => '"{value}" could not be read as a {kind}.',
            'ar' => 'تعذّرت قراءة "{value}" على أنه {kind_ar}.',
            'fix' => 'Correct the value in the file, or edit it here.',
            'check' => static function (Invoice $i) {
                $out = [];
                foreach ($i->importIssues as $x) {
                    if (in_array($x['problem'], ['not_a_number', 'not_a_date'], true)) {
                        $num = $x['problem'] === 'not_a_number';
                        $out[] = ['field' => $x['field'], 'row' => $x['row'], 'value' => $x['value'],
                            'vars' => ['kind' => $num ? 'number' : 'date', 'kind_ar' => $num ? 'رقم' : 'تاريخ']];
                    }
                }
                return $out;
            },
        ],
        [
            'id' => 'TB-IMP-002', 'layer' => 1, 'severity' => 'warning', 'bt' => '', 'field' => '*',
            'cause' => 'Dates that could be read two ways',
            'en' => '"{value}" was read as {read_as} (day first). If you meant month first, correct it.',
            'ar' => 'تمت قراءة "{value}" على أنه {read_as} (اليوم أولاً). إذا كان الشهر أولاً فيرجى التصحيح.',
            'fix' => 'Use the format YYYY-MM-DD in the file to avoid this.',
            'check' => static function (Invoice $i) {
                $out = [];
                foreach ($i->importIssues as $x) {
                    if ($x['problem'] === 'ambiguous_date') {
                        $out[] = ['field' => $x['field'], 'row' => $x['row'], 'value' => $x['value'], 'vars' => ['read_as' => $x['read_as'] ?? '']];
                    }
                }
                return $out;
            },
        ],
        [
            'id' => 'TB-REQ-001', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-001', 'field' => 'invoice_number',
            'cause' => 'Invoice number missing',
            'en' => 'The invoice number is missing.', 'ar' => 'رقم الفاتورة مفقود.',
            'fix' => 'Map the column that holds the invoice number.',
            'check' => static fn (Invoice $i) => ($i->number === '' || str_starts_with($i->number, 'ROW-')) ? [[]] : [],
        ],
        [
            'id' => 'TB-REQ-002', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-002', 'field' => 'issue_date',
            'cause' => 'Invoice date missing',
            'en' => 'The invoice date is missing.', 'ar' => 'تاريخ الفاتورة مفقود.',
            'fix' => 'Add the invoice date.',
            'check' => static fn (Invoice $i) => $i->issueDate === '' ? [[]] : [],
        ],
        [
            'id' => 'TB-REQ-003', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-009', 'field' => 'due_date',
            'cause' => 'Payment due date missing',
            'en' => 'The payment due date is missing.', 'ar' => 'تاريخ استحقاق الدفع مفقود.',
            'fix' => 'Add a due date, or set standard payment terms in the company profile.',
            'check' => static fn (Invoice $i) => $i->dueDate === '' ? [[]] : [],
        ],
        [
            'id' => 'TB-REQ-004', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-005', 'field' => 'currency',
            'cause' => 'Currency code not valid',
            'en' => 'The currency "{value}" is not a 3-letter ISO 4217 code.', 'ar' => 'العملة "{value}" ليست رمزاً من ثلاثة أحرف وفق ISO 4217.',
            'fix' => 'Use a code such as AED, USD or EUR.',
            'check' => static fn (Invoice $i) => preg_match('/^[A-Z]{3}$/', $i->currency) ? [] : [['value' => $i->currency]],
        ],
        [
            'id' => 'TB-REQ-005', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-081', 'field' => 'payment_means',
            'cause' => 'Payment means code not valid',
            'en' => 'The payment means "{value}" is not a UNCL4461 code.', 'ar' => 'طريقة الدفع "{value}" ليست رمزاً من قائمة UNCL4461.',
            'fix' => 'Use 30 for bank transfer, 10 for cash, 20 for cheque or 48 for card.',
            'check' => static fn (Invoice $i) => preg_match('/^(\d{1,3}|ZZZ)$/', $i->paymentMeansCode) ? [] : [['value' => $i->paymentMeansCode]],
        ],
        [
            'id' => 'TB-REQ-006', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-044', 'field' => 'buyer_name',
            'cause' => 'Buyer name missing',
            'en' => 'The buyer name is missing.', 'ar' => 'اسم المشتري مفقود.',
            'fix' => 'Map the customer name column.',
            'check' => static fn (Invoice $i) => $i->buyer->name === '' ? [[]] : [],
        ],
        [
            'id' => 'TB-SELLER-001', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBG-04', 'field' => 'seller_profile',
            'cause' => 'Company profile incomplete',
            'en' => 'Your company profile is missing: {missing}.', 'ar' => 'ملف شركتك ينقصه: {missing}.',
            'fix' => 'Complete the company profile once; it fills the seller fields on every invoice.',
            'check' => static function (Invoice $i) {
                $s = $i->seller;
                $missing = array_keys(array_filter([
                    'legal name' => $s->name === '', 'TRN' => $s->trn === '', 'trade licence' => $s->legalId === '',
                    'address line 1' => $s->street === '', 'city' => $s->city === '', 'emirate' => $s->emirate === '',
                ]));
                return $missing ? [['vars' => ['missing' => implode(', ', $missing)]]] : [];
            },
        ],
        [
            'id' => 'IBR-144-AE', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBG-08', 'field' => 'buyer_street',
            'cause' => 'Buyer address incomplete',
            'en' => 'The buyer address is missing its {missing}.', 'ar' => 'عنوان المشتري ينقصه: {missing_ar}.',
            'fix' => 'Add the address once in the buyer directory and it is reused.',
            'check' => static function (Invoice $i) use ($isAE) {
                $b = $i->buyer;
                $m = [];
                $ar = [];
                if ($b->street === '') { $m[] = 'address line 1'; $ar[] = 'سطر العنوان الأول'; }
                if ($b->city === '') { $m[] = 'city'; $ar[] = 'المدينة'; }
                if ($isAE($b->countryCode) && $b->emirate === '') { $m[] = 'emirate'; $ar[] = 'الإمارة'; }
                if (!$m) {
                    return [];
                }
                $field = $b->street === '' ? 'buyer_street' : ($b->city === '' ? 'buyer_city' : 'buyer_emirate');
                return [['field' => $field, 'vars' => ['missing' => implode(', ', $m), 'missing_ar' => implode('، ', $ar)], 'cause' => 'IBR-144-AE|' . implode(',', $m)]];
            },
        ],
        [
            'id' => 'IBR-128-AE', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-054', 'field' => 'buyer_emirate',
            'cause' => 'Emirate not a valid code',
            'en' => '"{value}" is not a UAE emirate code.', 'ar' => '"{value}" ليس رمز إمارة صالحاً.',
            'fix' => 'Use AUH, DXB, SHJ, UAQ, FUJ, AJM or RAK.',
            'check' => static function (Invoice $i) use ($isAE) {
                $out = [];
                if ($isAE($i->buyer->countryCode) && $i->buyer->emirate !== '' && !isset(Codes::EMIRATES[$i->buyer->emirate])) {
                    $out[] = ['value' => $i->buyer->emirate];
                }
                if ($i->seller->emirate !== '' && !isset(Codes::EMIRATES[$i->seller->emirate])) {
                    $out[] = ['field' => 'seller_profile', 'value' => $i->seller->emirate];
                }
                return $out;
            },
        ],
        [
            'id' => 'TB-REQ-007', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-055', 'field' => 'buyer_country',
            'cause' => 'Buyer country missing',
            'en' => 'The buyer country is missing or not a 2-letter code ("{value}").', 'ar' => 'بلد المشتري مفقود أو ليس رمزاً من حرفين ("{value}").',
            'fix' => 'Use AE for UAE buyers.',
            'check' => static fn (Invoice $i) => preg_match('/^[A-Z]{2}$/', $i->buyer->countryCode) ? [] : [['value' => $i->buyer->countryCode]],
        ],
        [
            'id' => 'TB-LINE-000', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBG-25', 'field' => 'item_name',
            'cause' => 'Invoice has no lines',
            'en' => 'The invoice has no lines.', 'ar' => 'الفاتورة لا تحتوي على بنود.',
            'fix' => 'Map the item, quantity and price columns.',
            'check' => static fn (Invoice $i) => $i->lines === [] ? [[]] : [],
        ],
        [
            'id' => 'IBR-025', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-153', 'field' => 'item_name',
            'cause' => 'Item name missing',
            'en' => 'Line {line} has no item name.', 'ar' => 'البند {line} بلا اسم صنف.',
            'fix' => 'Add an item name or description.',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => $l->itemName === ''),
        ],
        [
            'id' => 'IBR-022', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-129', 'field' => 'quantity',
            'cause' => 'Quantity missing or zero',
            'en' => 'Line {line} has no quantity, or it is zero.', 'ar' => 'البند {line} بلا كمية أو الكمية صفر.',
            'fix' => 'Add the quantity.',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => $l->quantity === '' || Dec::of($l->quantity)->isZero()),
        ],
        [
            'id' => 'IBR-026', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-146', 'field' => 'unit_price',
            'cause' => 'Unit price missing or negative',
            'en' => 'Line {line} has no unit price, or it is negative.', 'ar' => 'البند {line} بلا سعر وحدة أو السعر سالب.',
            'fix' => 'Add the unit price before VAT. Use a credit note for reductions.',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => $l->price === '' || Dec::of($l->price)->isNegative()),
        ],
        [
            'id' => 'IBR-023', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-130', 'field' => 'unit',
            'cause' => 'Unit of measure not valid',
            'en' => 'Line {line}: "{value}" is not a UN/ECE unit code.', 'ar' => 'البند {line}: "{value}" ليس رمز وحدة UN/ECE.',
            'fix' => 'Use a code such as C62 (unit), H87 (piece), HUR (hour) or KGM (kg).',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => preg_match('/^[A-Z0-9]{2,3}$/', $l->unitCode) ? null : ['value' => $l->unitCode]),
        ],
        [
            'id' => 'TB-W-UNIT', 'layer' => 1, 'severity' => 'warning', 'bt' => 'IBT-130', 'field' => 'unit',
            'cause' => 'Unusual unit code',
            'en' => 'Line {line}: "{value}" is a valid-looking code but not one tax-bridge knows. Check it is a UN/ECE Rec 20 code.',
            'ar' => 'البند {line}: الرمز "{value}" غير معروف لدينا. تأكد أنه من رموز UN/ECE.',
            'fix' => 'Most invoices use C62, H87, HUR or KGM.',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => preg_match('/^[A-Z0-9]{2,3}$/', $l->unitCode) && !in_array($l->unitCode, Codes::KNOWN_UNITS, true) ? ['value' => $l->unitCode] : null),
        ],
        [
            'id' => 'IBR-145-AE', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-151', 'field' => 'vat_category',
            'cause' => 'VAT category missing',
            'en' => 'Line {line} has no VAT category{rate_note}.', 'ar' => 'البند {line} بلا فئة ضريبة.',
            'fix' => 'Choose standard (S), zero-rated (Z), exempt (E), out of scope (O) or reverse charge (AE). tax-bridge never guesses between zero-rated, exempt and out of scope.',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => $l->vatCategory === ''
                ? ['vars' => ['rate_note' => $l->vatRate !== '' ? ' (rate ' . $l->vatRate . '% alone is not enough)' : '']] : null),
        ],
        [
            'id' => 'IBR-139-AE', 'layer' => 1, 'severity' => 'error', 'bt' => 'IBT-151', 'field' => 'vat_category',
            'cause' => 'VAT category not recognised',
            'en' => 'Line {line}: "{value}" is not a UAE VAT category.', 'ar' => 'البند {line}: "{value}" ليست فئة ضريبة إماراتية.',
            'fix' => 'Use S, Z, E, O or AE.',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => $l->vatCategory !== '' && !isset(Codes::VAT_CATEGORIES[$l->vatCategory]) ? ['value' => $l->vatCategory] : null),
        ],

        // ---------------------------------------------------------------- Layer 2: identifiers

        [
            'id' => 'IBR-132-AE', 'layer' => 2, 'severity' => 'error', 'bt' => 'IBT-048', 'field' => 'buyer_trn',
            'cause' => 'TRN not valid',
            'en' => '"{value}" is not a valid TRN. A TRN has 15 digits, starts with 1 and ends with 03.',
            'ar' => '"{value}" ليس رقم تسجيل ضريبي صالحاً. يتكون من 15 رقماً ويبدأ بـ 1 وينتهي بـ 03.',
            'fix' => 'Check the TRN on the buyer\'s VAT certificate.',
            'check' => static function (Invoice $i) use ($trnOk) {
                $out = [];
                if ($i->buyer->trn !== '' && !$trnOk($i->buyer->trn)) {
                    $out[] = ['value' => $i->buyer->trn];
                }
                if ($i->seller->trn !== '' && !$trnOk($i->seller->trn)) {
                    $out[] = ['field' => 'seller_profile', 'value' => $i->seller->trn];
                }
                return $out;
            },
        ],
        [
            'id' => 'IBR-148-AE', 'layer' => 2, 'severity' => 'error', 'bt' => 'IBT-034', 'field' => 'seller_profile',
            'cause' => 'Seller electronic address not valid',
            'en' => 'Your Peppol address must be 0235 followed by your 10-digit TIN (the first 10 digits of your TRN). It is "{value}".',
            'ar' => 'يجب أن يكون عنوانك في Peppol هو 0235 متبوعاً برقم TIN المكون من 10 أرقام (أول 10 أرقام من TRN). القيمة الحالية "{value}".',
            'fix' => 'Correct the TRN in the company profile; the address is derived from it.',
            'check' => static function (Invoice $i) {
                $s = $i->seller;
                $ok = $s->endpointScheme === Codes::SCHEME_UAE && preg_match('/^\d{10}$/', $s->endpointId) && $s->endpointId === $s->tin();
                return $ok || $s->trn === '' ? [] : [['value' => $s->endpointScheme . ':' . $s->endpointId]];
            },
        ],
        [
            'id' => 'TB-ID-001', 'layer' => 2, 'severity' => 'error', 'bt' => 'IBT-049', 'field' => 'buyer_endpoint',
            'cause' => 'Buyer Peppol address not valid',
            'en' => 'The buyer\'s Peppol address "{value}" should be 0235 followed by a 10-digit TIN.',
            'ar' => 'عنوان المشتري في Peppol "{value}" يجب أن يكون 0235 متبوعاً بـ TIN من 10 أرقام.',
            'fix' => 'Leave it empty and tax-bridge builds it from the buyer\'s TRN.',
            'check' => static fn (Invoice $i) => ($i->buyer->endpointScheme === Codes::SCHEME_UAE && preg_match('/^\d{10}$/', $i->buyer->endpointId))
                ? [] : [['value' => $i->buyer->endpointScheme . ':' . $i->buyer->endpointId]],
        ],
        [
            'id' => 'IBR-173-AE', 'layer' => 2, 'severity' => 'error', 'bt' => 'BTAE-15', 'field' => 'seller_profile',
            'cause' => 'Seller legal registration type not valid',
            'en' => 'Your legal registration type "{value}" must be TL, EID, PAS or CD.', 'ar' => 'نوع التسجيل القانوني "{value}" يجب أن يكون TL أو EID أو PAS أو CD.',
            'fix' => 'Most companies use TL (trade licence).',
            'check' => static fn (Invoice $i) => $i->seller->legalId !== '' && !isset(Codes::LEGAL_ID_TYPES[$i->seller->legalIdType]) ? [['value' => $i->seller->legalIdType]] : [],
        ],
        [
            'id' => 'IBR-183-AE', 'layer' => 2, 'severity' => 'error', 'bt' => 'BTAE-16', 'field' => 'buyer_legal_id_type',
            'cause' => 'Buyer legal registration type not valid',
            'en' => 'The buyer legal registration type "{value}" must be TL, EID, PAS or CD.', 'ar' => 'نوع التسجيل القانوني للمشتري "{value}" يجب أن يكون TL أو EID أو PAS أو CD.',
            'fix' => 'Use TL for a trade licence.',
            'check' => static fn (Invoice $i) => $i->buyer->legalId !== '' && !isset(Codes::LEGAL_ID_TYPES[$i->buyer->legalIdType]) ? [['value' => $i->buyer->legalIdType]] : [],
        ],
        [
            'id' => 'IBR-010-AE', 'layer' => 2, 'severity' => 'error', 'bt' => 'BTAE-19', 'field' => 'buyer_legal_id',
            'cause' => 'Passport without issuing country',
            'en' => 'A passport is used as the legal ID, so the issuing country is needed.', 'ar' => 'تم استخدام جواز سفر كهوية قانونية، لذا يلزم بلد الإصدار.',
            'fix' => 'Add the passport\'s issuing country in the buyer directory.',
            'check' => static function (Invoice $i) {
                $out = [];
                foreach (['buyer' => 'buyer_legal_id', 'seller' => 'seller_profile'] as $p => $field) {
                    if ($i->$p->legalIdType === 'PAS' && $i->$p->legalIdAuthority === '') {
                        $out[] = ['field' => $field];
                    }
                }
                return $out;
            },
        ],
        [
            'id' => 'TB-ID-002', 'layer' => 2, 'severity' => 'error', 'bt' => 'IBT-048', 'field' => 'buyer_trn',
            'cause' => 'Buyer TRN or legal ID missing',
            'en' => 'The buyer has neither a TRN nor a legal registration ID.', 'ar' => 'لا يوجد للمشتري رقم تسجيل ضريبي ولا رقم تسجيل قانوني.',
            'fix' => 'Add the buyer\'s TRN, or their trade licence if they are not VAT registered. Saved once, reused on every invoice.',
            'check' => static fn (Invoice $i) => ($i->buyer->countryCode === 'AE' && $i->buyer->trn === '' && $i->buyer->legalId === '') ? [[]] : [],
        ],
        [
            'id' => 'TB-W-ID-003', 'layer' => 2, 'severity' => 'warning', 'bt' => 'IBT-048', 'field' => 'buyer_trn',
            'cause' => 'Buyer without TRN',
            'en' => 'The buyer has no TRN. If they are VAT registered, add it.', 'ar' => 'لا يوجد رقم تسجيل ضريبي للمشتري. إن كان مسجلاً فأضفه.',
            'fix' => 'Tax invoices to VAT-registered buyers must carry the buyer TRN.',
            'check' => static fn (Invoice $i) => ($i->typeCode !== Codes::TYPE_OUT_OF_SCOPE && $i->buyer->countryCode === 'AE' && $i->buyer->trn === '' && $i->buyer->legalId !== '') ? [[]] : [],
        ],
        [
            'id' => 'TB-ID-004', 'layer' => 2, 'severity' => 'error', 'bt' => 'IBT-047', 'field' => 'buyer_legal_id',
            'cause' => 'Commercial invoice without buyer legal ID',
            'en' => 'A commercial (out of scope) invoice needs the buyer\'s legal registration ID.', 'ar' => 'الفاتورة التجارية (خارج النطاق) تتطلب رقم التسجيل القانوني للمشتري.',
            'fix' => 'Add the buyer\'s trade licence number.',
            'types' => [Codes::TYPE_OUT_OF_SCOPE],
            'check' => static fn (Invoice $i) => ($i->buyer->countryCode === 'AE' && $i->buyer->legalId === '') ? [[]] : [],
        ],

        // ---------------------------------------------------------------- Layer 3: tax logic

        [
            'id' => 'IBR-154-AE', 'layer' => 3, 'severity' => 'error', 'bt' => 'BTAE-02', 'field' => 'transaction_flags',
            'cause' => 'Transaction type flags not valid',
            'en' => 'The transaction type "{value}" must be 8 digits of 0 or 1.', 'ar' => 'نوع المعاملة "{value}" يجب أن يتكون من 8 خانات من 0 أو 1.',
            'fix' => 'Leave it empty for an ordinary invoice (00000000).',
            'check' => static fn (Invoice $i) => preg_match('/^[01]{8}$/', $i->transactionFlags) ? [] : [['value' => $i->transactionFlags]],
        ],
        [
            'id' => 'TB-FLAG-001', 'layer' => 3, 'severity' => 'blocked', 'bt' => 'BTAE-02', 'field' => 'transaction_flags',
            'cause' => 'Invoice type not supported yet',
            'en' => 'This is marked as {flag}. tax-bridge does not support {flag} invoices yet, so it cannot be sent from here.',
            'ar' => 'هذه الفاتورة مصنفة على أنها {flag}. لا يدعم tax-bridge هذا النوع بعد.',
            'fix' => 'Send this one through your ASP\'s portal for now.',
            'check' => static function (Invoice $i) {
                $out = [];
                foreach (Codes::UNSUPPORTED_FLAGS as $f) {
                    if ($i->flag($f)) {
                        $out[] = ['vars' => ['flag' => Codes::FLAG_LABELS[$f]], 'cause' => 'TB-FLAG-001|' . $f];
                    }
                }
                return $out;
            },
        ],
        [
            'id' => 'IBR-190-AE', 'layer' => 3, 'severity' => 'error', 'bt' => 'IBT-152', 'field' => 'vat_rate',
            'cause' => 'Standard rate is not 5%',
            'en' => 'Line {line} is standard rated at {value}%. The UAE standard rate must be exactly 5.00%.',
            'ar' => 'البند {line} بنسبة {value}%. يجب أن تكون النسبة الأساسية 5.00% بالضبط.',
            'fix' => 'Change the rate to 5, or pick the right VAT category. tax-bridge never changes a rate for you.',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => $l->vatCategory === 'S' && !Dec::eq($l->vatRate, '5') ? ['value' => $l->vatRate] : null),
        ],
        [
            'id' => 'IBR-120-AE', 'layer' => 3, 'severity' => 'error', 'bt' => 'IBT-152', 'field' => 'vat_rate',
            'cause' => 'Zero-rated or reverse charge line with a rate',
            'en' => 'Line {line} is {cat} but has a VAT rate of {value}%. It must be 0.', 'ar' => 'البند {line} من فئة {cat} ولكن نسبته {value}%. يجب أن تكون 0.',
            'fix' => 'Set the rate to 0, or change the category.',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => in_array($l->vatCategory, ['Z', 'AE'], true) && $l->vatRate !== '' && !Dec::of($l->vatRate)->isZero()
                ? ['value' => $l->vatRate, 'vars' => ['cat' => Codes::VAT_CATEGORIES[$l->vatCategory]]] : null),
        ],
        [
            'id' => 'IBR-163-AE', 'layer' => 3, 'severity' => 'error', 'bt' => 'IBT-152', 'field' => 'vat_rate',
            'cause' => 'Exempt or out-of-scope line with a rate',
            'en' => 'Line {line} is {cat} and must not carry a VAT rate (it has {value}%).', 'ar' => 'البند {line} من فئة {cat} ويجب ألا يحمل نسبة ضريبة.',
            'fix' => 'Remove the rate, or change the category.',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => in_array($l->vatCategory, ['E', 'O'], true) && $l->vatRate !== ''
                ? ['value' => $l->vatRate, 'vars' => ['cat' => Codes::VAT_CATEGORIES[$l->vatCategory]]] : null),
        ],
        [
            'id' => 'IBR-167-AE', 'layer' => 3, 'severity' => 'error', 'bt' => 'IBT-185', 'field' => 'exemption_code',
            'cause' => 'Exempt line without exemption reason',
            'en' => 'Line {line} is exempt but has no exemption reason code.', 'ar' => 'البند {line} معفى لكن بلا رمز سبب الإعفاء.',
            'fix' => 'Add the exemption reason code from the AE-Exempt code list, and a short reason.',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => $l->vatCategory === 'E' && $l->exemptionReasonCode === ''),
        ],
        [
            'id' => 'IBR-103-AE', 'layer' => 3, 'severity' => 'error', 'bt' => 'IBT-048', 'field' => 'buyer_trn',
            'cause' => 'Reverse charge without buyer TRN',
            'en' => 'Line {line} is reverse charge, which needs the buyer\'s TRN.', 'ar' => 'البند {line} خاضع للاحتساب العكسي ويتطلب رقم التسجيل الضريبي للمشتري.',
            'fix' => 'Add the buyer TRN in the buyer directory.',
            'check' => static fn (Invoice $i) => $i->buyer->trn === '' ? array_slice($lines($i, fn (InvoiceLine $l) => $l->vatCategory === 'AE'), 0, 1) : [],
        ],
        [
            'id' => 'IBR-122-AE', 'layer' => 3, 'severity' => 'error', 'bt' => 'IBT-151', 'field' => 'vat_category',
            'cause' => 'Commercial invoice with a VAT-bearing category',
            'en' => 'Line {line}: a commercial (out of scope) invoice can only use exempt, out of scope or zero-rated, not "{value}".',
            'ar' => 'البند {line}: الفاتورة التجارية تقبل فقط فئات معفى أو خارج النطاق أو نسبة صفر.',
            'fix' => 'Issue a tax invoice instead, or change the category.',
            'types' => [Codes::TYPE_OUT_OF_SCOPE],
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => !in_array($l->vatCategory, ['E', 'O', 'Z', ''], true) ? ['value' => $l->vatCategory] : null),
        ],
        [
            'id' => 'IBR-159-AE', 'layer' => 3, 'severity' => 'error', 'bt' => 'BTAE-04', 'field' => 'exchange_rate',
            'cause' => 'Foreign currency without exchange rate',
            'en' => 'The invoice is in {currency}, so an exchange rate to AED is needed.', 'ar' => 'الفاتورة بعملة {currency}، لذا يلزم سعر صرف إلى الدرهم.',
            'fix' => 'Add the rate used for VAT, e.g. 3.6725 for USD.',
            'check' => static fn (Invoice $i) => ($i->currency !== 'AED' && ($i->exchangeRate === '' || !Dec::of($i->exchangeRate)->isPositive())) ? [['vars' => ['currency' => $i->currency]]] : [],
        ],
        [
            'id' => 'IBR-175-AE', 'layer' => 3, 'severity' => 'error', 'bt' => 'BTAE-04', 'field' => 'exchange_rate',
            'cause' => 'Exchange rate has too many decimals',
            'en' => 'The exchange rate {value} has more than 6 decimal places.', 'ar' => 'سعر الصرف {value} يحتوي على أكثر من 6 خانات عشرية.',
            'fix' => 'Round the rate to 6 decimals. tax-bridge does not round rates for you because it changes AED amounts.',
            'check' => static fn (Invoice $i) => ($i->currency !== 'AED' && $i->exchangeRate !== '' && Dec::scale($i->exchangeRate) > 6) ? [['value' => $i->exchangeRate]] : [],
        ],
        [
            'id' => 'IBR-158-AE', 'layer' => 3, 'severity' => 'error', 'bt' => '', 'field' => 'credit_reason_code',
            'cause' => 'Credit note without reason code',
            'en' => 'A credit note needs a reason code.', 'ar' => 'إشعار الدائن يتطلب رمز السبب.',
            'fix' => 'Pick the reason from the credit note reason code list.',
            'types' => [Codes::TYPE_CREDIT_NOTE],
            'check' => static fn (Invoice $i) => $i->creditReasonCode === '' ? [[]] : [],
        ],
        [
            'id' => 'IBR-055-AE', 'layer' => 3, 'severity' => 'error', 'bt' => 'IBT-025', 'field' => 'preceding_invoice',
            'cause' => 'Credit note without original invoice',
            'en' => 'A credit note must reference the original invoice number (except reason VD).', 'ar' => 'يجب أن يشير إشعار الدائن إلى رقم الفاتورة الأصلية (باستثناء السبب VD).',
            'fix' => 'Add the number of the invoice being credited.',
            'types' => [Codes::TYPE_CREDIT_NOTE],
            'check' => static fn (Invoice $i) => ($i->precedingInvoiceNumber === '' && strtoupper($i->creditReasonCode) !== 'VD') ? [[]] : [],
        ],
        [
            'id' => 'TB-W-CN-001', 'layer' => 3, 'severity' => 'warning', 'bt' => '', 'field' => 'credit_reason_code',
            'cause' => 'Credit note reason code not confirmed',
            'en' => 'Reason code "{value}" is not in tax-bridge\'s confirmed list yet. Check it against the official code list.',
            'ar' => 'رمز السبب "{value}" غير موجود في قائمتنا المؤكدة بعد. يرجى التحقق منه.',
            'fix' => '',
            'types' => [Codes::TYPE_CREDIT_NOTE],
            'check' => static fn (Invoice $i) => ($i->creditReasonCode !== '' && !isset(Codes::CREDIT_REASONS_KNOWN[strtoupper($i->creditReasonCode)])) ? [['value' => $i->creditReasonCode]] : [],
        ],
        [
            'id' => 'TB-NEG-001', 'layer' => 3, 'severity' => 'error', 'bt' => 'IBT-131', 'field' => 'line_net',
            'cause' => 'Negative line on a tax invoice',
            'en' => 'Line {line} comes to {value}, a negative amount. Reductions, refunds and cancellations must be issued as credit notes.',
            'ar' => 'البند {line} قيمته {value} وهي سالبة. التخفيضات والمرتجعات تصدر كإشعار دائن.',
            'fix' => 'Remove the line and issue a credit note against the original invoice.',
            'types' => [Codes::TYPE_TAX_INVOICE, Codes::TYPE_OUT_OF_SCOPE],
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => $l->netAmount !== '' && Dec::of($l->netAmount)->isNegative() ? ['value' => $l->netAmount] : null),
        ],
        [
            'id' => 'TB-W-EXP-001', 'layer' => 3, 'severity' => 'warning', 'bt' => 'BTAE-02', 'field' => 'buyer_country',
            'cause' => 'Foreign buyer charged standard rate',
            'en' => 'The buyer is in {value} and line {line} is charged 5% VAT. If this is an export, it is usually zero-rated and the export flag applies.',
            'ar' => 'المشتري في {value} والبند {line} خاضع لنسبة 5%. إن كانت هذه صادرات فهي عادة بنسبة صفر.',
            'fix' => 'Check the VAT treatment with your adviser.',
            'check' => static fn (Invoice $i) => ($i->buyer->countryCode !== '' && $i->buyer->countryCode !== 'AE')
                ? array_map(fn ($h) => $h + ['value' => $i->buyer->countryCode], array_slice($lines($i, fn (InvoiceLine $l) => $l->vatCategory === 'S'), 0, 1)) : [],
        ],

        // ---------------------------------------------------------------- Layer 4: arithmetic

        [
            'id' => 'IBR-147-AE', 'layer' => 4, 'severity' => 'error', 'bt' => 'IBT-131', 'field' => 'line_net',
            'cause' => 'Line amount does not match quantity × price',
            'en' => 'Line {line}: the file says {file}, but quantity × price{adj} gives {calc}.',
            'ar' => 'البند {line}: الملف يذكر {file} لكن الكمية × السعر تعطي {calc}.',
            'fix' => 'Correct the quantity, price or discount. Amounts are never changed for you.',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => ($l->sourceNetAmount !== '' && $l->netAmount !== ''
                && Dec::of($l->sourceNetAmount)->minus(Dec::of($l->netAmount))->abs()->isGreaterThan('0.01'))
                ? ['vars' => ['file' => Dec::fmt($l->sourceNetAmount), 'calc' => Dec::fmt($l->netAmount),
                    'adj' => ($l->allowance !== '' || $l->charge !== '') ? ' ± discounts and charges' : '']] : null),
        ],
        [
            'id' => 'TB-W-VAT-001', 'layer' => 4, 'severity' => 'warning', 'bt' => 'IBT-117', 'field' => 'vat_amount',
            'cause' => 'VAT in the file differs from the rules',
            'en' => 'Line {line}: the file shows VAT of {file}; the line comes to {calc} at its rate. tax-bridge sends {calc}.',
            'ar' => 'البند {line}: الملف يظهر ضريبة {file} بينما الحساب يعطي {calc}. سيتم إرسال {calc}.',
            'fix' => 'Usually a rounding difference. Check your source system if it is more than a few fils.',
            'check' => static fn (Invoice $i) => $lines($i, fn (InvoiceLine $l) => ($l->sourceVatAmount !== '' && $l->vatAmount !== ''
                && !Dec::of($l->sourceVatAmount)->abs()->minus(Dec::of($l->vatAmount))->abs()->isLessThanOrEqualTo('0.01'))
                ? ['vars' => ['file' => Dec::fmt($l->sourceVatAmount), 'calc' => Dec::fmt($l->vatAmount)]] : null),
        ],
        [
            'id' => 'TB-W-TOT-001', 'layer' => 4, 'severity' => 'warning', 'bt' => 'IBT-112', 'field' => 'invoice_total',
            'cause' => 'Invoice total in the file differs',
            'en' => 'The file\'s total is {file}, but the lines come to {calc} including VAT.', 'ar' => 'إجمالي الملف {file} لكن البنود تعطي {calc} شاملة الضريبة.',
            'fix' => 'Check for a missing line or a discount the file applies at invoice level.',
            'check' => static fn (Invoice $i) => ($i->sourceTotal !== '' && $i->taxInclusive !== ''
                && Dec::of($i->sourceTotal)->abs()->minus(Dec::of($i->taxInclusive))->abs()->isGreaterThan('0.05'))
                ? [['vars' => ['file' => Dec::fmt($i->sourceTotal), 'calc' => Dec::fmt($i->taxInclusive)]]] : [],
        ],

        // ---------------------------------------------------------------- Beyond the official rules (warnings)

        [
            'id' => 'TB-W-DUP-001', 'layer' => 5, 'severity' => 'warning', 'bt' => 'IBT-001', 'field' => 'invoice_number',
            'cause' => 'Invoice number already sent',
            'en' => 'Invoice number {value} has already been sent from tax-bridge.', 'ar' => 'رقم الفاتورة {value} تم إرساله سابقاً.',
            'fix' => 'If this is a correction, issue a credit note and a new invoice instead.',
            'check' => static fn (Invoice $i, Context $c) => in_array($i->number, $c->sentNumbers, true) ? [['value' => $i->number]] : [],
        ],
        [
            'id' => 'TB-W-TRN-001', 'layer' => 5, 'severity' => 'warning', 'bt' => 'IBT-048', 'field' => 'buyer_trn',
            'cause' => 'Buyer TRN differs from the saved one',
            'en' => 'The TRN {value} differs from the one saved for {name} ({saved}).', 'ar' => 'رقم التسجيل {value} يختلف عن المحفوظ لـ {name} ({saved}).',
            'fix' => 'If the buyer\'s TRN changed, update it in the buyer directory.',
            'check' => static function (Invoice $i, Context $c) {
                if ($c->directory === null || $i->buyer->trn === '') {
                    return [];
                }
                $saved = $c->directory->findBuyer($i->buyer->name, '');
                return ($saved !== null && $saved->trn !== '' && $saved->trn !== $i->buyer->trn)
                    ? [['value' => $i->buyer->trn, 'vars' => ['name' => $saved->name, 'saved' => $saved->trn]]] : [];
            },
        ],
        [
            'id' => 'TB-W-DATE-001', 'layer' => 5, 'severity' => 'warning', 'bt' => 'IBT-002', 'field' => 'issue_date',
            'cause' => 'Invoice date far from today',
            'en' => 'The invoice date {value} is {days} days {dir} today.', 'ar' => 'تاريخ الفاتورة {value} يبعد {days} يوماً عن اليوم.',
            'fix' => 'Check the date. VAT-registered businesses issue within the VAT Law\'s tax invoice timeline.',
            'check' => static function (Invoice $i, Context $c) use ($isDate) {
                if (!$isDate($i->issueDate)) {
                    return [];
                }
                $diff = (int) $c->today->diff(new DateTimeImmutable($i->issueDate))->format('%r%a');
                if ($diff > 7 || $diff < -60) {
                    return [['value' => $i->issueDate, 'vars' => ['days' => abs($diff), 'dir' => $diff > 0 ? 'after' : 'before']]];
                }
                return [];
            },
        ],
        [
            'id' => 'TB-W-DUE-001', 'layer' => 5, 'severity' => 'warning', 'bt' => 'IBT-009', 'field' => 'due_date',
            'cause' => 'Due date before invoice date',
            'en' => 'The due date {value} is before the invoice date.', 'ar' => 'تاريخ الاستحقاق {value} يسبق تاريخ الفاتورة.',
            'fix' => 'Check the dates.',
            'check' => static fn (Invoice $i) => ($isDate($i->dueDate) && $isDate($i->issueDate) && $i->dueDate < $i->issueDate) ? [['value' => $i->dueDate]] : [],
        ],
        [
            'id' => 'TB-W-PM-001', 'layer' => 5, 'severity' => 'warning', 'bt' => 'IBT-081', 'field' => 'payment_means',
            'cause' => 'Unusual payment means code',
            'en' => 'Payment means code {value} is uncommon. Check it is the one you mean.', 'ar' => 'رمز طريقة الدفع {value} غير شائع. تأكد منه.',
            'fix' => '30 is bank transfer.',
            'check' => static fn (Invoice $i) => (preg_match('/^(\d{1,3}|ZZZ)$/', $i->paymentMeansCode) && !isset(Codes::PAYMENT_MEANS[$i->paymentMeansCode])) ? [['value' => $i->paymentMeansCode]] : [],
        ],
        [
            'id' => 'TB-I-PEPPOL-001', 'layer' => 5, 'severity' => 'warning', 'bt' => 'IBT-049', 'field' => 'buyer_endpoint',
            'cause' => 'Buyer not on Peppol yet',
            'en' => 'The buyer is not on Peppol yet. The e-invoice still goes to the FTA\'s fixed endpoint, and the buyer may also need a PDF or paper copy.',
            'ar' => 'المشتري غير مسجل في Peppol بعد. ستُرسل الفاتورة إلى العنوان الثابت، وقد يحتاج المشتري نسخة PDF أو ورقية.',
            'fix' => 'No action needed in tax-bridge.',
            'check' => static fn (Invoice $i) => $i->buyer->endpointId === Codes::ENDPOINT_NOT_ONBOARDED ? [[]] : [],
        ],
    ],
];
