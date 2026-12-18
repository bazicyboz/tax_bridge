<?php

declare(strict_types=1);

namespace TaxBridge\Domain;

/**
 * Code values used by PINT AE v1.0.4.
 * Sources are noted per constant; anything marked ASSUMPTION should be checked
 * against the official PINT AE code list files before production use.
 */
final class Codes
{
    /** Specification identifier, IBT-024. Source: published PINT AE sample file (not yet checked against the official schematron). */
    public const CUSTOMIZATION_ID = 'urn:peppol:pint:billing-1@ae-1';
    /** Business process type, IBT-023. Same source as above. */
    public const PROFILE_ID = 'urn:peppol:bis:billing';

    /** UAE Peppol electronic address scheme (rules doc: "UAE businesses use scheme 0235"). */
    public const SCHEME_UAE = '0235';

    /** Fixed endpoints from the UAE Electronic Invoicing Guidelines V2.1 (per rules doc). */
    public const ENDPOINT_NOT_ONBOARDED = '9900000098';
    public const ENDPOINT_EXPORT = '9900000099';
    public const ENDPOINT_DEEMED_SUPPLY = '9900000097';

    public const TYPE_TAX_INVOICE = '380';
    public const TYPE_CREDIT_NOTE = '381';
    public const TYPE_OUT_OF_SCOPE = '480';

    public const INVOICE_TYPES = [
        self::TYPE_TAX_INVOICE => 'Tax invoice',
        self::TYPE_CREDIT_NOTE => 'Credit note',
        self::TYPE_OUT_OF_SCOPE => 'Commercial invoice (out of scope of VAT)',
    ];

    /** IBR-128-AE */
    public const EMIRATES = [
        'AUH' => 'Abu Dhabi',
        'DXB' => 'Dubai',
        'SHJ' => 'Sharjah',
        'UAQ' => 'Umm Al Quwain',
        'FUJ' => 'Fujairah',
        'AJM' => 'Ajman',
        'RAK' => 'Ras Al Khaimah',
    ];

    /** Names people type, mapped to the emirate code (safe auto-fix). */
    public const EMIRATE_ALIASES = [
        'abu dhabi' => 'AUH', 'abudhabi' => 'AUH', 'ad' => 'AUH', 'al ain' => 'AUH', 'أبوظبي' => 'AUH', 'ابوظبي' => 'AUH',
        'dubai' => 'DXB', 'dxb' => 'DXB', 'دبي' => 'DXB',
        'sharjah' => 'SHJ', 'shj' => 'SHJ', 'الشارقة' => 'SHJ',
        'umm al quwain' => 'UAQ', 'umm al-quwain' => 'UAQ', 'umm al qaiwain' => 'UAQ', 'uaq' => 'UAQ', 'أم القيوين' => 'UAQ',
        'fujairah' => 'FUJ', 'fujeirah' => 'FUJ', 'fuj' => 'FUJ', 'الفجيرة' => 'FUJ',
        'ajman' => 'AJM', 'ajm' => 'AJM', 'عجمان' => 'AJM',
        'ras al khaimah' => 'RAK', 'ras al-khaimah' => 'RAK', 'rak' => 'RAK', 'رأس الخيمة' => 'RAK',
    ];

    /** Legal registration identifier types, BTAE-15 / BTAE-16 (IBR-173-AE, IBR-183-AE). */
    public const LEGAL_ID_TYPES = [
        'TL' => 'Trade licence',
        'EID' => 'Emirates ID',
        'PAS' => 'Passport',
        'CD' => 'Cabinet decision',
    ];

    /** AE VAT category codes (docs.peppol.eu AETaxCat). "Standard rate additional VAT" is not supported in v1. */
    public const VAT_CATEGORIES = [
        'S' => 'Standard rate (5%)',
        'Z' => 'Zero rated',
        'E' => 'Exempt',
        'O' => 'Out of scope / not subject to VAT',
        'AE' => 'Reverse charge',
    ];

    public const STANDARD_RATE = '5.00';

    /**
     * Transaction type flags (BTAE-02, IBR-154-AE): 8 positions of 0/1.
     * ASSUMPTION: position order taken from the rules doc listing; confirm against the AE-TransType code list.
     */
    public const FLAG_POSITIONS = [
        0 => 'free_zone',
        1 => 'deemed_supply',
        2 => 'margin_scheme',
        3 => 'summary_invoice',
        4 => 'continuous_supply',
        5 => 'disclosed_agent',
        6 => 'ecommerce',
        7 => 'export',
    ];

    public const FLAG_LABELS = [
        'free_zone' => 'Free Zone',
        'deemed_supply' => 'Deemed supply',
        'margin_scheme' => 'Margin scheme',
        'summary_invoice' => 'Summary invoice',
        'continuous_supply' => 'Continuous supply',
        'disclosed_agent' => 'Disclosed agent billing',
        'ecommerce' => 'E-commerce',
        'export' => 'Export',
    ];

    /** Flags v1 detects but does not support yet (MVP spec, non-goals). */
    public const UNSUPPORTED_FLAGS = ['margin_scheme', 'summary_invoice', 'continuous_supply', 'disclosed_agent', 'ecommerce'];

    /** Common UNCL4461 payment means codes. Others are accepted with a warning. */
    public const PAYMENT_MEANS = [
        '10' => 'Cash',
        '20' => 'Cheque',
        '30' => 'Credit transfer',
        '31' => 'Debit transfer',
        '42' => 'Payment to bank account',
        '48' => 'Bank card',
        '49' => 'Direct debit',
        '57' => 'Standing agreement',
        '58' => 'SEPA credit transfer',
        '59' => 'SEPA direct debit',
        '68' => 'Online payment service',
        '97' => 'Clearing between partners',
        'ZZZ' => 'Mutually defined',
    ];

    /** Friendly unit names mapped to UN/ECE Rec 20 codes (safe auto-fix). */
    public const UNIT_ALIASES = [
        'pcs' => 'H87', 'pc' => 'H87', 'piece' => 'H87', 'pieces' => 'H87', 'nos' => 'H87', 'no' => 'H87',
        'ea' => 'EA', 'each' => 'EA', 'unit' => 'C62', 'units' => 'C62', 'one' => 'C62',
        'hr' => 'HUR', 'hrs' => 'HUR', 'hour' => 'HUR', 'hours' => 'HUR',
        'day' => 'DAY', 'days' => 'DAY', 'month' => 'MON', 'months' => 'MON', 'mon' => 'MON', 'year' => 'ANN', 'yr' => 'ANN',
        'kg' => 'KGM', 'kgs' => 'KGM', 'g' => 'GRM', 'ton' => 'TNE', 'tonne' => 'TNE', 'mt' => 'TNE',
        'm' => 'MTR', 'meter' => 'MTR', 'metre' => 'MTR', 'sqm' => 'MTK', 'm2' => 'MTK', 'cbm' => 'MTQ', 'm3' => 'MTQ',
        'l' => 'LTR', 'ltr' => 'LTR', 'litre' => 'LTR', 'liter' => 'LTR',
        'set' => 'SET', 'sets' => 'SET', 'box' => 'BX', 'boxes' => 'BX', 'pack' => 'PK', 'pkt' => 'PK', 'lot' => 'LO', 'job' => 'E48', 'service' => 'E48',
    ];

    public const KNOWN_UNITS = ['H87', 'EA', 'C62', 'HUR', 'DAY', 'MON', 'ANN', 'KGM', 'GRM', 'TNE', 'MTR', 'MTK', 'MTQ', 'LTR', 'SET', 'BX', 'PK', 'LO', 'E48', 'XPP', 'WEE', 'MIN', 'KWH', 'KMT', 'CMT', 'MMT', 'XBX', 'XPK'];

    /**
     * Credit note reason codes. Only VD is confirmed (IBR-055-AE: no original reference needed).
     * ASSUMPTION: load the full list from the official code list file; unknown codes give a warning, not an error.
     */
    public const CREDIT_REASONS_KNOWN = [
        'VD' => 'Volume discount (no original invoice reference needed)',
    ];

    public const COUNTRY_ALIASES = [
        'uae' => 'AE', 'u.a.e' => 'AE', 'u.a.e.' => 'AE', 'united arab emirates' => 'AE', 'الإمارات' => 'AE',
        'ksa' => 'SA', 'saudi arabia' => 'SA', 'india' => 'IN', 'oman' => 'OM', 'qatar' => 'QA', 'bahrain' => 'BH', 'kuwait' => 'KW',
        'uk' => 'GB', 'united kingdom' => 'GB', 'usa' => 'US', 'united states' => 'US', 'pakistan' => 'PK', 'egypt' => 'EG',
    ];
}
