<?php

declare(strict_types=1);

namespace TaxBridge\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use TaxBridge\App\Workflow;
use TaxBridge\Domain\Company;
use TaxBridge\Domain\Invoice;
use TaxBridge\Provider\MockAspAdapter;
use TaxBridge\Provider\StatusEvent;
use TaxBridge\Storage\Store;
use TaxBridge\Xml\StructuralGate;
use TaxBridge\Xml\UblWriter;
use ZipArchive;

final class ProviderAndWorkflowTest extends TestCase
{
    use Pipeline;

    private string $dir;
    private Workflow $app;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/tb-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        copy(self::samples('mock-peppol-directory.json'), $this->dir . '/mock-peppol-directory.json');
        $this->app = new Workflow(new Store($this->dir . '/db.sqlite'), new MockAspAdapter($this->dir . '/mock-asp'), new StructuralGate(), today: new DateTimeImmutable('2026-12-18'));
        $this->app->store->saveCompany(self::company());
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->dir);
    }

    private function import(string $file): int
    {
        $batch = $this->app->upload(self::samples($file), $file);
        $this->app->applyMapping($batch, $this->app->suggestMapping($batch)['mapping']);
        return $batch;
    }

    private function idOf(string $number): int
    {
        return $this->app->store->findByNumber($number)['id'];
    }

    public function testMockProviderLifecycle(): void
    {
        $asp = new MockAspAdapter($this->dir . '/asp2');
        $r = $asp->submit('0235:1001234567', 'X-1', (new UblWriter())->write(self::invoice()));
        $this->assertTrue($r->accepted);
        $states = [];
        for ($i = 0; $i < 4; $i++) {
            $events = $asp->fetchStatus($r->submissionId);
            $states[] = end($events)->state;
        }
        $this->assertSame([StatusEvent::ACCEPTED, StatusEvent::DELIVERED, StatusEvent::REPORTED, StatusEvent::REPORTED], $states);
        $this->assertFalse($asp->submit('0235:1', 'X-2', 'not xml')->accepted);
    }

    public function testFullFlowFromUploadToReported(): void
    {
        $batch = $this->import('invoices-valid.csv');
        $rows = $this->app->store->invoices($batch);
        $this->assertCount(4, $rows);
        foreach ($rows as $r) {
            $this->assertSame(Invoice::STATUS_READY, $r['invoice']->status, $r['invoice']->number);
        }
        $this->assertGreaterThanOrEqual(3, count($this->app->store->buyers()), 'Clean buyers are learned into the directory');

        $sent = $this->app->sendReady($batch);
        $this->assertSame(4, $sent['sent']);
        $id = $this->idOf('INV-2026-0101');
        foreach ([Invoice::STATUS_ACCEPTED, Invoice::STATUS_DELIVERED, Invoice::STATUS_REPORTED] as $expected) {
            $this->assertSame($expected, $this->app->refresh($id));
        }
        $this->assertCount(4, $this->app->store->events($id));

        // A sent invoice cannot be edited or sent twice.
        $this->assertFalse($this->app->send($id)['ok']);
        $this->expectException(\RuntimeException::class);
        $this->app->edit($id, ['number' => 'changed']);
    }

    public function testFixingErrorsInTheAppMakesInvoicesReady(): void
    {
        $this->import('invoices-invalid.csv');
        $id = $this->idOf('BAD-002');
        $this->assertSame(Invoice::STATUS_NEEDS_FIXES, $this->app->store->invoice($id)['invoice']->status);
        $findings = $this->app->edit($id, ['buyer' => ['city' => 'Dubai', 'emirate' => 'DXB'], 'lines' => [['vatRate' => '5']]]);
        $this->assertSame([], self::errorIds($findings));
        $this->assertSame(Invoice::STATUS_READY, $this->app->store->invoice($id)['invoice']->status);

        $id5 = $this->idOf('BAD-005');
        $findings = $this->app->edit($id5, ['lines' => [['quantity' => '3', 'price' => '500', 'acceptCalculated' => '1']]]);
        $this->assertSame([], self::errorIds($findings), 'Accepting the calculated amount stops the comparison with the figure in the file');
    }

    public function testRejectedInvoiceCanBeFixedAndSentAgain(): void
    {
        $this->import('invoices-valid.csv');
        $id = $this->idOf('INV-2026-0102');
        $this->app->edit($id, ['number' => 'REJECT-ME-1']);
        $this->assertTrue($this->app->send($id)['ok']);
        $this->app->refresh($id); // accepted
        $this->assertSame(Invoice::STATUS_REJECTED, $this->app->refresh($id));
        $this->app->edit($id, ['number' => 'INV-2026-0102']);
        $this->assertTrue($this->app->send($id)['ok']);
    }

    public function testCreditNoteFromSentInvoice(): void
    {
        $this->import('invoices-valid.csv');
        $id = $this->idOf('INV-2026-0101');
        $this->app->send($id);
        $cn = $this->app->creditNoteFrom($id);
        $row = $this->app->store->invoice($cn);
        $this->assertTrue($row['invoice']->isCreditNote());
        $this->assertSame('INV-2026-0101', $row['invoice']->precedingInvoiceNumber);
        $this->assertContains('IBR-158-AE', self::errorIds($row['findings']), 'Reason code must be chosen by the user');
        $this->app->edit($cn, ['creditReasonCode' => 'VD', 'creditReasonText' => 'Volume discount']);
        $this->assertTrue($this->app->send($cn)['ok']);
    }

    public function testDuplicateNumberWarning(): void
    {
        $this->import('invoices-valid.csv');
        $this->app->send($this->idOf('INV-2026-0103'));
        $batch2 = $this->import('invoices-valid.csv');
        $again = array_values(array_filter($this->app->store->invoices($batch2), fn ($r) => $r['invoice']->number === 'INV-2026-0103'))[0];
        $this->assertContains('TB-W-DUP-001', array_map(fn ($f) => $f->ruleId, $again['findings']));
    }

    public function testExportZipHasXmlAndIndex(): void
    {
        $batch = $this->import('invoices-invalid.csv');
        $this->app->edit($this->idOf('BAD-003'), ['lines' => [['exemptionReasonCode' => 'VATEX-AE-EDUCATION', 'exemptionReasonText' => 'Education']]]);
        $zip = $this->app->exportZip($batch, $this->dir . '/exports');
        $z = new ZipArchive();
        $this->assertTrue($z->open($zip));
        $this->assertNotFalse($z->locateName('index.csv'));
        $this->assertNotFalse($z->locateName('xml/BAD-003.xml'));
        $this->assertFalse($z->locateName('xml/BAD-001.xml'), 'Invoices with errors are listed in the index but get no XML');
        $z->close();
    }

    public function testMappingTemplateIsRemembered(): void
    {
        $batch = $this->app->upload(self::samples('invoices-valid.csv'), 'a.csv');
        $map = $this->app->suggestMapping($batch)['mapping'];
        $map[array_search('note', $map, true) ?: 99] = '';
        $this->app->applyMapping($batch, $map, null, 'My export');
        $batch2 = $this->app->upload(self::samples('invoices-valid.csv'), 'b.csv');
        $this->assertSame('My export', $this->app->suggestMapping($batch2)['template']);
    }

    public function testReadiness(): void
    {
        $checks = array_column($this->app->readiness(), 'ok', 'label');
        $this->assertTrue($checks['Company profile complete (name, TRN, trade licence, address, emirate)']);
        $this->app->store->saveCompany(new Company());
        $this->assertFalse(array_column($this->app->readiness(), 'ok', 'label')['Company profile complete (name, TRN, trade licence, address, emirate)']);
    }
}
