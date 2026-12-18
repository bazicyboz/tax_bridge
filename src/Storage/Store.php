<?php

declare(strict_types=1);

namespace TaxBridge\Storage;

use PDO;
use TaxBridge\Domain\Company;
use TaxBridge\Domain\Invoice;
use TaxBridge\Domain\Party;
use TaxBridge\Enrich\BuyerDirectory;
use TaxBridge\Enrich\MemoryBuyerDirectory;
use TaxBridge\Provider\StatusEvent;
use TaxBridge\Validation\Finding;

/**
 * SQLite storage for the prototype. One file, no server. The real product would use
 * the framework's database layer; the method names here are the seam to port.
 */
final class Store implements BuyerDirectory
{
    private PDO $db;

    public function __construct(string $file)
    {
        $dir = dirname($file);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $this->db = new PDO('sqlite:' . $file, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->migrate();
    }

    private function migrate(): void
    {
        $this->db->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS buyers (
                id INTEGER PRIMARY KEY, name_key TEXT NOT NULL UNIQUE, trn TEXT NOT NULL DEFAULT '',
                data TEXT NOT NULL, updated_at TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS mapping_templates (
                id INTEGER PRIMARY KEY, name TEXT NOT NULL, signature TEXT NOT NULL UNIQUE, mapping TEXT NOT NULL, created_at TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS batches (
                id INTEGER PRIMARY KEY, filename TEXT NOT NULL, created_at TEXT NOT NULL,
                table_data TEXT NOT NULL, mapping TEXT, preset TEXT);
            CREATE TABLE IF NOT EXISTS invoices (
                id INTEGER PRIMARY KEY, batch_id INTEGER REFERENCES batches(id) ON DELETE CASCADE,
                number TEXT NOT NULL, type_code TEXT NOT NULL, status TEXT NOT NULL,
                data TEXT NOT NULL, findings TEXT NOT NULL DEFAULT '[]',
                submission_id TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
            CREATE INDEX IF NOT EXISTS invoices_batch ON invoices(batch_id);
            CREATE TABLE IF NOT EXISTS status_events (
                id INTEGER PRIMARY KEY, invoice_id INTEGER NOT NULL REFERENCES invoices(id) ON DELETE CASCADE,
                state TEXT NOT NULL, source TEXT NOT NULL, at TEXT NOT NULL, detail TEXT NOT NULL DEFAULT '', errors TEXT NOT NULL DEFAULT '[]');
            CREATE TABLE IF NOT EXISTS audit_log (
                id INTEGER PRIMARY KEY, at TEXT NOT NULL, invoice_id INTEGER, action TEXT NOT NULL, detail TEXT NOT NULL DEFAULT '');
            SQL);
    }

    private function now(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }

    // ---- company profile ------------------------------------------------

    public function company(): Company
    {
        $v = $this->setting('company');
        return Company::fromArray($v ? (array) json_decode($v, true) : []);
    }

    public function saveCompany(Company $c): void
    {
        $this->setSetting('company', json_encode($c->toArray(), JSON_UNESCAPED_UNICODE));
        $this->audit(null, 'company.saved', $c->legalName);
    }

    public function setting(string $key): ?string
    {
        $s = $this->db->prepare('SELECT value FROM settings WHERE key = ?');
        $s->execute([$key]);
        $v = $s->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    public function setSetting(string $key, string $value): void
    {
        $this->db->prepare('INSERT INTO settings(key, value) VALUES(?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value')
            ->execute([$key, $value]);
    }

    // ---- buyer directory -------------------------------------------------

    public function findBuyer(string $name, string $trn): ?Party
    {
        if ($trn !== '') {
            $s = $this->db->prepare('SELECT data FROM buyers WHERE trn = ? LIMIT 1');
            $s->execute([$trn]);
            if ($d = $s->fetchColumn()) {
                return Party::fromArray((array) json_decode((string) $d, true));
            }
        }
        $key = MemoryBuyerDirectory::key($name);
        if ($key === '') {
            return null;
        }
        $s = $this->db->prepare('SELECT data FROM buyers WHERE name_key = ?');
        $s->execute([$key]);
        $d = $s->fetchColumn();
        return $d ? Party::fromArray((array) json_decode((string) $d, true)) : null;
    }

    public function saveBuyer(Party $buyer): void
    {
        $key = MemoryBuyerDirectory::key($buyer->name);
        if ($key === '') {
            return;
        }
        $this->db->prepare('INSERT INTO buyers(name_key, trn, data, updated_at) VALUES(?, ?, ?, ?)
            ON CONFLICT(name_key) DO UPDATE SET trn = excluded.trn, data = excluded.data, updated_at = excluded.updated_at')
            ->execute([$key, $buyer->trn, json_encode($buyer->toArray(), JSON_UNESCAPED_UNICODE), $this->now()]);
    }

    /** @return array<int, array{id:int, party:Party, updated_at:string}> */
    public function buyers(): array
    {
        $out = [];
        foreach ($this->db->query('SELECT id, data, updated_at FROM buyers ORDER BY name_key') as $r) {
            $out[] = ['id' => (int) $r['id'], 'party' => Party::fromArray((array) json_decode($r['data'], true)), 'updated_at' => $r['updated_at']];
        }
        return $out;
    }

    public function buyer(int $id): ?Party
    {
        $s = $this->db->prepare('SELECT data FROM buyers WHERE id = ?');
        $s->execute([$id]);
        $d = $s->fetchColumn();
        return $d ? Party::fromArray((array) json_decode((string) $d, true)) : null;
    }

    public function updateBuyer(int $id, Party $p): void
    {
        $this->db->prepare('UPDATE buyers SET name_key = ?, trn = ?, data = ?, updated_at = ? WHERE id = ?')
            ->execute([MemoryBuyerDirectory::key($p->name), $p->trn, json_encode($p->toArray(), JSON_UNESCAPED_UNICODE), $this->now(), $id]);
    }

    // ---- mapping templates -------------------------------------------------

    public static function signature(array $headers): string
    {
        return sha1(implode('|', array_map(fn ($h) => mb_strtolower(trim((string) $h)), $headers)));
    }

    public function templateFor(array $headers): ?array
    {
        $s = $this->db->prepare('SELECT name, mapping FROM mapping_templates WHERE signature = ?');
        $s->execute([self::signature($headers)]);
        $r = $s->fetch();
        return $r ? ['name' => $r['name'], 'mapping' => (array) json_decode($r['mapping'], true)] : null;
    }

    public function saveTemplate(string $name, array $headers, array $mapping): void
    {
        $this->db->prepare('INSERT INTO mapping_templates(name, signature, mapping, created_at) VALUES(?, ?, ?, ?)
            ON CONFLICT(signature) DO UPDATE SET name = excluded.name, mapping = excluded.mapping')
            ->execute([$name, self::signature($headers), json_encode($mapping), $this->now()]);
    }

    // ---- batches -------------------------------------------------------------

    public function createBatch(string $filename, array $table): int
    {
        $this->db->prepare('INSERT INTO batches(filename, created_at, table_data) VALUES(?, ?, ?)')
            ->execute([$filename, $this->now(), json_encode($table, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
        $id = (int) $this->db->lastInsertId();
        $this->audit(null, 'batch.uploaded', "#$id $filename");
        return $id;
    }

    public function batch(int $id): ?array
    {
        $s = $this->db->prepare('SELECT * FROM batches WHERE id = ?');
        $s->execute([$id]);
        $r = $s->fetch();
        if (!$r) {
            return null;
        }
        $r['table'] = json_decode($r['table_data'], true);
        $r['mapping'] = $r['mapping'] !== null ? json_decode($r['mapping'], true) : null;
        unset($r['table_data']);
        return $r;
    }

    public function setBatchMapping(int $id, array $mapping, ?string $preset): void
    {
        $this->db->prepare('UPDATE batches SET mapping = ?, preset = ? WHERE id = ?')->execute([json_encode($mapping), $preset, $id]);
    }

    /** @return array<int, array> newest first, with status counts */
    public function batches(): array
    {
        $rows = $this->db->query('SELECT id, filename, created_at FROM batches ORDER BY id DESC')->fetchAll();
        foreach ($rows as &$r) {
            $s = $this->db->prepare('SELECT status, COUNT(*) n FROM invoices WHERE batch_id = ? GROUP BY status');
            $s->execute([$r['id']]);
            $r['counts'] = array_column($s->fetchAll(), 'n', 'status');
        }
        return $rows;
    }

    public function clearBatchInvoices(int $batchId): void
    {
        $this->db->prepare("DELETE FROM invoices WHERE batch_id = ? AND status NOT IN ('sent','accepted','delivered','reported','rejected')")->execute([$batchId]);
    }

    // ---- invoices --------------------------------------------------------------

    /** @param Finding[] $findings */
    public function saveInvoice(?int $id, ?int $batchId, Invoice $inv, array $findings): int
    {
        $data = json_encode($inv->toArray(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $f = json_encode(array_map(fn (Finding $x) => $x->toArray(), $findings), JSON_UNESCAPED_UNICODE);
        if ($id === null) {
            $this->db->prepare('INSERT INTO invoices(batch_id, number, type_code, status, data, findings, created_at, updated_at) VALUES(?,?,?,?,?,?,?,?)')
                ->execute([$batchId, $inv->number, $inv->typeCode, $inv->status, $data, $f, $this->now(), $this->now()]);
            return (int) $this->db->lastInsertId();
        }
        $this->db->prepare('UPDATE invoices SET number = ?, type_code = ?, status = ?, data = ?, findings = ?, updated_at = ? WHERE id = ?')
            ->execute([$inv->number, $inv->typeCode, $inv->status, $data, $f, $this->now(), $id]);
        return $id;
    }

    /** @return array{id:int, batch_id:?int, invoice:Invoice, findings:Finding[], submission_id:?string}|null */
    public function invoice(int $id): ?array
    {
        $s = $this->db->prepare('SELECT * FROM invoices WHERE id = ?');
        $s->execute([$id]);
        $r = $s->fetch();
        return $r ? $this->hydrate($r) : null;
    }

    /** @return array<int, array> */
    public function invoices(?int $batchId = null, ?array $statuses = null): array
    {
        $sql = 'SELECT * FROM invoices WHERE 1=1';
        $args = [];
        if ($batchId !== null) {
            $sql .= ' AND batch_id = ?';
            $args[] = $batchId;
        }
        if ($statuses) {
            $sql .= ' AND status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')';
            array_push($args, ...$statuses);
        }
        $s = $this->db->prepare($sql . ' ORDER BY id');
        $s->execute($args);
        return array_map([$this, 'hydrate'], $s->fetchAll());
    }

    /** Invoice numbers already handed to the ASP (for the duplicate check). */
    public function sentNumbers(?int $exceptId = null): array
    {
        $s = $this->db->prepare("SELECT number FROM invoices WHERE submission_id IS NOT NULL AND id != ?");
        $s->execute([$exceptId ?? 0]);
        return $s->fetchAll(PDO::FETCH_COLUMN);
    }

    public function findByNumber(string $number): ?array
    {
        $s = $this->db->prepare('SELECT * FROM invoices WHERE number = ? ORDER BY id DESC LIMIT 1');
        $s->execute([$number]);
        $r = $s->fetch();
        return $r ? $this->hydrate($r) : null;
    }

    private function hydrate(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'batch_id' => $r['batch_id'] !== null ? (int) $r['batch_id'] : null,
            'invoice' => Invoice::fromArray((array) json_decode($r['data'], true)),
            'findings' => array_map(fn ($f) => Finding::fromArray($f), (array) json_decode($r['findings'], true)),
            'submission_id' => $r['submission_id'],
            'updated_at' => $r['updated_at'],
        ];
    }

    public function setSubmission(int $invoiceId, string $submissionId, string $status): void
    {
        $this->db->prepare('UPDATE invoices SET submission_id = ?, status = ?, updated_at = ? WHERE id = ?')
            ->execute([$submissionId, $status, $this->now(), $invoiceId]);
        $s = $this->db->prepare('SELECT data FROM invoices WHERE id = ?');
        $s->execute([$invoiceId]);
        $data = (array) json_decode((string) $s->fetchColumn(), true);
        $data['status'] = $status;
        $this->db->prepare('UPDATE invoices SET data = ? WHERE id = ?')->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $invoiceId]);
    }

    public function setStatus(int $invoiceId, string $status): void
    {
        $s = $this->db->prepare('SELECT data FROM invoices WHERE id = ?');
        $s->execute([$invoiceId]);
        $data = (array) json_decode((string) $s->fetchColumn(), true);
        $data['status'] = $status;
        $this->db->prepare('UPDATE invoices SET status = ?, data = ?, updated_at = ? WHERE id = ?')
            ->execute([$status, json_encode($data, JSON_UNESCAPED_UNICODE), $this->now(), $invoiceId]);
    }

    /** After a rejection the document can be fixed and sent again under a new provider reference. */
    public function clearSubmission(int $invoiceId): void
    {
        $this->db->prepare('UPDATE invoices SET submission_id = NULL WHERE id = ?')->execute([$invoiceId]);
    }

    // ---- status timeline and audit ------------------------------------------------

    /** Replaces the stored timeline with what the provider reports (the provider is the source of truth). */
    public function replaceEvents(int $invoiceId, array $events): void
    {
        $this->db->prepare('DELETE FROM status_events WHERE invoice_id = ?')->execute([$invoiceId]);
        $ins = $this->db->prepare('INSERT INTO status_events(invoice_id, state, source, at, detail, errors) VALUES(?,?,?,?,?,?)');
        foreach ($events as $e) {
            /** @var StatusEvent $e */
            $ins->execute([$invoiceId, $e->state, $e->source, $e->at, $e->detail, json_encode($e->errors, JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function events(int $invoiceId): array
    {
        $s = $this->db->prepare('SELECT state, source, at, detail, errors FROM status_events WHERE invoice_id = ? ORDER BY id');
        $s->execute([$invoiceId]);
        return array_map(function ($r) {
            $r['errors'] = (array) json_decode($r['errors'], true);
            return $r;
        }, $s->fetchAll());
    }

    public function audit(?int $invoiceId, string $action, string $detail = ''): void
    {
        $this->db->prepare('INSERT INTO audit_log(at, invoice_id, action, detail) VALUES(?,?,?,?)')
            ->execute([$this->now(), $invoiceId, $action, $detail]);
    }

    public function auditLog(?int $invoiceId = null, int $limit = 200): array
    {
        if ($invoiceId !== null) {
            $s = $this->db->prepare('SELECT * FROM audit_log WHERE invoice_id = ? ORDER BY id DESC LIMIT ' . $limit);
            $s->execute([$invoiceId]);
        } else {
            $s = $this->db->query('SELECT * FROM audit_log ORDER BY id DESC LIMIT ' . $limit);
        }
        return $s->fetchAll();
    }
}
