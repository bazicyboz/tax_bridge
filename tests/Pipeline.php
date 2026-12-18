<?php

declare(strict_types=1);

namespace TaxBridge\Tests;

use DateTimeImmutable;
use TaxBridge\Domain\Company;
use TaxBridge\Domain\Invoice;
use TaxBridge\Enrich\Enricher;
use TaxBridge\Enrich\MemoryBuyerDirectory;
use TaxBridge\Import\ColumnMapper;
use TaxBridge\Import\InvoiceAssembler;
use TaxBridge\Import\TableReader;
use TaxBridge\Validation\Context;
use TaxBridge\Validation\Finding;
use TaxBridge\Validation\Validator;

/** Runs a sample file through import, enrichment and validation, the way the app does. */
trait Pipeline
{
    protected static function samples(string $file = ''): string
    {
        return dirname(__DIR__) . '/samples' . ($file !== '' ? '/' . $file : '');
    }

    protected static function company(): Company
    {
        return Company::fromArray(json_decode((string) file_get_contents(self::samples('company.json')), true));
    }

    protected static function context(): Context
    {
        return new Context(self::company(), null, [], new DateTimeImmutable('2026-12-18'));
    }

    /** @return array<string, array{invoice: Invoice, findings: Finding[]}> keyed by invoice number */
    protected static function runFile(string $file, ?string $preset = null): array
    {
        $table = (new TableReader())->read(self::samples($file), $file);
        $mapper = new ColumnMapper();
        $mapping = $mapper->suggest($table['headers'], $table['rows'], $preset ?? $mapper->detectPreset($table['headers']));
        $enricher = new Enricher(self::company(), new MemoryBuyerDirectory());
        $validator = new Validator();
        $out = [];
        foreach ((new InvoiceAssembler())->assemble($table, $mapping) as $inv) {
            $enricher->enrich($inv);
            $out[$inv->number] = ['invoice' => $inv, 'findings' => $validator->validate($inv, self::context())];
        }
        return $out;
    }

    /** @param Finding[] $findings @return string[] rule IDs of errors (not warnings) */
    protected static function errorIds(array $findings): array
    {
        return array_values(array_map(fn (Finding $f) => $f->ruleId, array_filter($findings, fn (Finding $f) => $f->severity !== Finding::WARNING)));
    }

    /** Builds a minimal, valid standard-rated invoice in memory. */
    protected static function invoice(array $lines = [['Widget', '2', '100.00', 'S', '5']]): Invoice
    {
        $inv = new Invoice();
        $inv->number = 'T-1';
        $inv->issueDate = '2026-12-18';
        $inv->buyer->name = 'Falcon Logistics LLC';
        $inv->buyer->trn = '100987654300003';
        $inv->buyer->street = 'Warehouse 7';
        $inv->buyer->city = 'Dubai';
        $inv->buyer->emirate = 'Dubai';
        foreach ($lines as $i => [$name, $qty, $price, $cat, $rate]) {
            $l = new \TaxBridge\Domain\InvoiceLine();
            $l->id = (string) ($i + 1);
            $l->itemName = $name;
            $l->quantity = $qty;
            $l->price = $price;
            $l->vatCategory = $cat;
            $l->vatRate = $rate;
            $inv->lines[] = $l;
        }
        (new Enricher(self::company()))->enrich($inv);
        return $inv;
    }
}
