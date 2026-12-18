<?php

declare(strict_types=1);

namespace TaxBridge\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TaxBridge\Support\Dec;

final class DecTest extends TestCase
{
    public static function values(): array
    {
        return [
            ['AED 1,200.50', '1200.5'], ['5%', '5'], ['(123.40)', '-123.4'], [' 7 ', '7'], [0.1 + 0.2, '0.3'], ['abc', null], ['', null],
        ];
    }

    #[DataProvider('values')]
    public function testParse(mixed $in, ?string $out): void
    {
        $this->assertSame($out, Dec::parse($in));
    }

    public function testMoneyRoundsHalfUp(): void
    {
        $this->assertSame('2.68', Dec::money('2.675'));
        $this->assertSame('1,234.50', Dec::fmt('1234.5'));
        $this->assertTrue(Dec::eq('5', '5.00'));
    }
}
