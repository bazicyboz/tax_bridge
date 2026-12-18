<?php

declare(strict_types=1);

namespace TaxBridge\Tests;

use PHPUnit\Framework\TestCase;
use TaxBridge\Domain\Codes;
use TaxBridge\Domain\Party;
use TaxBridge\Enrich\Enricher;
use TaxBridge\Enrich\MemoryBuyerDirectory;
use TaxBridge\Provider\ParticipantLookup;

final class EnricherTest extends TestCase
{
    use Pipeline;

    public function testSellerComesFromProfileAndEndpointFromTrn(): void
    {
        $inv = self::invoice();
        $this->assertSame('Desert Bloom Trading LLC', $inv->seller->name);
        $this->assertSame(Codes::SCHEME_UAE, $inv->seller->endpointScheme);
        $this->assertSame('1001234567', $inv->seller->endpointId);
        $this->assertSame('DXB', $inv->buyer->emirate, 'Emirate names become codes');
        $this->assertSame('AE', $inv->buyer->countryCode);
        $this->assertSame('1009876543', $inv->buyer->endpointId);
        $this->assertSame('00000000', $inv->transactionFlags);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $inv->uuid);
    }

    public function testBuyerNotOnPeppolGoesToTheFtaEndpoint(): void
    {
        $lookup = new class () implements ParticipantLookup {
            public function isOnPeppol(string $scheme, string $id): ?bool
            {
                return false;
            }
        };
        $inv = self::invoice();
        $inv->buyer->endpointId = '';
        (new Enricher(self::company(), null, $lookup))->enrich($inv);
        $this->assertSame('9900000098', $inv->buyer->endpointId);
    }

    public function testExportUsesTheExportEndpoint(): void
    {
        $inv = self::invoice();
        $inv->buyer->countryCode = 'GB';
        $inv->buyer->trn = '';
        $inv->buyer->endpointId = '';
        $inv->setFlag('export', true);
        (new Enricher(self::company()))->enrich($inv);
        $this->assertSame('9900000099', $inv->buyer->endpointId);
    }

    public function testDirectoryFillsGapsWithoutOverwriting(): void
    {
        $dir = new MemoryBuyerDirectory();
        $saved = new Party();
        $saved->name = 'Falcon Logistics L.L.C.';
        $saved->trn = '100987654300003';
        $saved->street = 'Warehouse 7 Al Quoz 3';
        $saved->city = 'Dubai';
        $saved->emirate = 'DXB';
        $dir->saveBuyer($saved);

        $inv = self::invoice();
        $inv->buyer->emirate = '';
        $inv->buyer->street = 'Typed in the file';
        (new Enricher(self::company(), $dir))->enrich($inv);
        $this->assertSame('DXB', $inv->buyer->emirate);
        $this->assertSame('Typed in the file', $inv->buyer->street);
        $this->assertNotEmpty($inv->autoFixes);
    }

    public function testRatesAndCategoriesAreNeverChangedForTheUser(): void
    {
        $inv = self::invoice([['A', '1', '100', 'S', '5.5']]);
        $this->assertSame('5.50', $inv->lines[0]->vatRate, 'Formatted, but still 5.5');
        $this->assertSame('S', $inv->lines[0]->vatCategory);
    }
}
