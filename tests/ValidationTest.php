<?php

declare(strict_types=1);

namespace TaxBridge\Tests;

use PHPUnit\Framework\TestCase;
use TaxBridge\Domain\Invoice;
use TaxBridge\Validation\Finding;
use TaxBridge\Validation\Validator;

final class ValidationTest extends TestCase
{
    use Pipeline;

    public function testCleanSamplePassesEveryRule(): void
    {
        foreach (self::runFile('invoices-valid.csv') as $number => $r) {
            $this->assertSame([], self::errorIds($r['findings']), "$number should have no errors");
            $this->assertSame(Invoice::STATUS_READY, Validator::statusFor($r['findings']));
        }
    }

    public function testSampleWithMistakesGetsTheRightErrors(): void
    {
        $r = self::runFile('invoices-invalid.csv');
        $expected = [
            'BAD-001' => ['IBR-132-AE'],                 // TRN too short
            'BAD-002' => ['IBR-144-AE', 'IBR-190-AE'],   // no emirate (city not recognised), 5.5% standard rate
            'BAD-003' => ['IBR-167-AE'],                 // exempt without a reason code
            'BAD-004' => ['TB-ID-002', 'IBR-103-AE'],    // reverse charge without buyer TRN
            'BAD-005' => ['IBR-147-AE'],                 // line amount in the file differs from qty x price
        ];
        foreach ($expected as $number => $ids) {
            $this->assertEqualsCanonicalizing($ids, self::errorIds($r[$number]['findings']), $number);
            $this->assertSame(Invoice::STATUS_NEEDS_FIXES, Validator::statusFor($r[$number]['findings']));
        }
    }

    public function testMessagesNameTheUsersColumnAndRowAndHaveArabic(): void
    {
        $f = self::runFile('invoices-invalid.csv')['BAD-001']['findings'][0];
        $this->assertStringStartsWith('Column ‘Customer TRN’, row 2:', $f->message);
        $this->assertStringContainsString('العمود', $f->messageAr);
        $this->assertNotSame('', $f->fixHint);
    }

    public function testTrnShape(): void
    {
        $ok = self::invoice();
        $this->assertSame([], self::errorIds((new Validator())->validate($ok, self::context())));
        foreach (['100987654300004', '200987654300003', '10098765430003'] as $bad) {
            $inv = self::invoice();
            $inv->buyer->trn = $bad;
            $this->assertContains('IBR-132-AE', self::errorIds((new Validator())->validate($inv, self::context())), $bad);
        }
    }

    public function testUnsupportedTransactionTypeIsBlockedNotAnError(): void
    {
        $inv = self::invoice();
        $inv->setFlag('margin_scheme', true);
        $findings = (new Validator())->validate($inv, self::context());
        $this->assertSame(Invoice::STATUS_BLOCKED, Validator::statusFor($findings));
        $this->assertContains('TB-FLAG-001', array_map(fn (Finding $f) => $f->ruleId, $findings));
    }

    public function testTotalsAreCalculatedNotCopied(): void
    {
        $inv = self::invoice([['A', '3', '33.33', 'S', '5'], ['B', '1', '10.00', 'Z', '0'], ['C', '1', '100.00', 'E', '']]);
        $this->assertSame('99.99', $inv->lines[0]->netAmount);
        $this->assertSame('5.00', $inv->lines[0]->vatAmount);
        $this->assertSame('209.99', $inv->taxExclusive);
        $this->assertSame('5.00', $inv->taxTotal);
        $this->assertSame('214.99', $inv->taxInclusive);
        $this->assertCount(3, $inv->vatBreakdown);
    }

    public function testRulePackIsVersionedAndEveryRuleHasBothLanguages(): void
    {
        $v = new Validator();
        $this->assertStringStartsWith('pint-ae-1.0.4', $v->version());
        foreach ($v->rules() as $r) {
            $this->assertNotSame('', $r['en'], $r['id']);
            $this->assertNotSame('', $r['ar'], $r['id']);
            $this->assertContains($r['severity'], ['error', 'warning', 'blocked'], $r['id']);
        }
    }
}
