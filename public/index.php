<?php

declare(strict_types=1);

/**
 * Front controller for the prototype's web screens. Run with:
 *   php -S localhost:8080 -t public
 * Every POST carries a CSRF token. All work is done by TaxBridge\App\Workflow.
 */

use TaxBridge\App\Workflow;
use TaxBridge\Domain\Codes;
use TaxBridge\Domain\Company;
use TaxBridge\Domain\Invoice;
use TaxBridge\Domain\Party;
use TaxBridge\Import\ColumnMapper;
use TaxBridge\Import\FieldCatalog;
use TaxBridge\Validation\Finding;
use TaxBridge\Web\Session;
use TaxBridge\Web\View;

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path)) {
    return false; // let the built-in server send static files
}

/** @var Workflow $app */
$app = require dirname(__DIR__) . '/bootstrap.php';
$view = new View(dirname(__DIR__) . '/views');
$store = $app->store;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
Session::start();

$redirect = static function (string $to): never {
    header('Location: ' . $to, true, 303);
    exit;
};
$notFound = static function () use ($view): never {
    http_response_code(404);
    echo $view->render('message', ['heading' => 'Not found', 'text' => 'That page does not exist.'], 'Not found');
    exit;
};

if ($method === 'POST' && !Session::checkCsrf($_POST['_csrf'] ?? null)) {
    http_response_code(419);
    echo $view->render('message', ['heading' => 'Form expired', 'text' => 'Please go back, reload the page and try again.'], 'Form expired');
    exit;
}

try {
    // ---- dashboard ------------------------------------------------------------------
    if ($path === '/' && $method === 'GET') {
        echo $view->render('dashboard', [
            'company' => $store->company(),
            'batches' => $store->batches(),
            'readiness' => $app->readiness(),
            'loose' => array_filter($store->invoices(), fn ($r) => $r['batch_id'] === null),
        ], 'tax-bridge');
        exit;
    }

    // ---- company profile ----------------------------------------------------------------
    if ($path === '/company') {
        if ($method === 'POST') {
            $c = Company::fromArray(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $_POST['company'] ?? []));
            $c->freeZone = isset($_POST['company']['freeZone']);
            $c->trn = preg_replace('/\D/', '', $c->trn) ?? '';
            $store->saveCompany($c);
            $n = $app->reprocessAll();
            Session::flash('ok', 'Company profile saved.' . ($n ? " Re-checked $n unsent invoices." : ''));
            $redirect('/company');
        }
        echo $view->render('company', ['company' => $store->company()], 'Company profile');
        exit;
    }

    if ($path === '/company/sample' && $method === 'POST') {
        $store->saveCompany(Company::fromArray(json_decode((string) file_get_contents(dirname(__DIR__) . '/samples/company.json'), true)));
        $app->reprocessAll();
        Session::flash('ok', 'Sample company loaded. Replace it with your own details before real use.');
        $redirect('/company');
    }

    // ---- upload and mapping ----------------------------------------------------------------
    if ($path === '/upload' && $method === 'POST') {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
            Session::flash('error', 'Choose a CSV or Excel file to upload.');
            $redirect('/');
        }
        $id = $app->upload($f['tmp_name'], $f['name']);
        $redirect("/batch/$id/map");
    }

    if ($path === '/upload-sample' && $method === 'POST') {
        $which = ($_POST['which'] ?? '') === 'invalid' ? 'invoices-invalid.csv' : 'invoices-valid.csv';
        $id = $app->upload(dirname(__DIR__) . '/samples/' . $which, $which);
        $redirect("/batch/$id/map");
    }

    if (preg_match('#^/batch/(\d+)/map$#', $path, $m)) {
        $id = (int) $m[1];
        $batch = $store->batch($id) ?? $notFound();
        if ($method === 'POST') {
            $preset = ($_POST['preset'] ?? '') !== '' ? (string) $_POST['preset'] : null;
            $n = $app->applyMapping($id, (array) ($_POST['map'] ?? []), $preset, (string) ($_POST['save_as'] ?? ''));
            Session::flash('ok', "Read $n " . ($n === 1 ? 'invoice' : 'invoices') . ' and checked them.');
            $redirect("/batch/$id");
        }
        $preset = isset($_GET['preset']) && $_GET['preset'] !== '' ? (string) $_GET['preset'] : null;
        $sug = $batch['mapping'] !== null && $preset === null
            ? ['mapping' => $batch['mapping'], 'preset' => $batch['preset'], 'template' => null]
            : $app->suggestMapping($id, $preset);
        echo $view->render('map', [
            'batch' => $batch, 'suggestion' => $sug, 'mapper' => new ColumnMapper(),
            'fields' => FieldCatalog::FIELDS, 'presets' => ColumnMapper::PRESETS,
        ], 'Match your columns');
        exit;
    }

    // ---- batch ----------------------------------------------------------------------------------
    if (preg_match('#^/batch/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        $batch = $store->batch($id) ?? $notFound();
        echo $view->render('batch', ['batch' => $batch, 'rows' => $store->invoices($id)], 'Upload: ' . $batch['filename']);
        exit;
    }
    if (preg_match('#^/batch/(\d+)/send$#', $path, $m) && $method === 'POST') {
        $r = $app->sendReady((int) $m[1]);
        Session::flash($r['sent'] ? 'ok' : 'error', "Sent {$r['sent']} to the provider." . ($r['skipped'] ? " {$r['skipped']} not sent: " . implode(' ', $r['messages']) : ''));
        $redirect('/batch/' . $m[1]);
    }
    if (preg_match('#^/batch/(\d+)/refresh$#', $path, $m) && $method === 'POST') {
        foreach ($store->invoices((int) $m[1]) as $r) {
            $app->refresh($r['id']);
        }
        Session::flash('ok', 'Statuses refreshed from the provider.');
        $redirect('/batch/' . $m[1]);
    }
    if (preg_match('#^/batch/(\d+)/export$#', $path, $m)) {
        $zip = $app->exportZip((int) $m[1], sys_get_temp_dir() . '/tax-bridge-exports');
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . basename($zip) . '"');
        readfile($zip);
        unlink($zip);
        exit;
    }

    // ---- invoice ------------------------------------------------------------------------------------
    if (preg_match('#^/invoice/(\d+)(?:/([a-z-]+))?$#', $path, $m)) {
        $id = (int) $m[1];
        $action = $m[2] ?? '';
        $row = $store->invoice($id) ?? $notFound();
        $back = "/invoice/$id";

        if ($action === '' && $method === 'POST') {
            $in = (array) ($_POST['inv'] ?? []);
            if (isset($in['flags_present'])) {
                $flags = '';
                foreach (Codes::FLAG_POSITIONS as $name) {
                    $flags .= isset($in['flags'][$name]) ? '1' : '0';
                }
                $in['transactionFlags'] = $flags;
            }
            unset($in['flags'], $in['flags_present']);
            $findings = $app->edit($id, $in, isset($_POST['save_buyer']));
            $errors = count(array_filter($findings, fn (Finding $f) => $f->severity !== Finding::WARNING));
            Session::flash($errors ? 'error' : 'ok', $errors ? "Saved. $errors " . ($errors === 1 ? 'problem is' : 'problems are') . ' left.' : 'Saved. This invoice is ready.');
            $redirect($back);
        }
        if ($action === 'apply-buyer' && $method === 'POST') {
            $n = $app->applyBuyerToAll($id);
            Session::flash('ok', "Buyer details saved in the directory and copied to $n other unsent " . ($n === 1 ? 'invoice' : 'invoices') . '.');
            $redirect($back);
        }
        if ($action === 'send' && $method === 'POST') {
            $r = $app->send($id);
            Session::flash($r['ok'] ? 'ok' : 'error', $r['message']);
            $redirect($back);
        }
        if ($action === 'refresh' && $method === 'POST') {
            $s = $app->refresh($id);
            Session::flash('ok', 'Status: ' . (Invoice::STATUS_LABELS[$s] ?? $s));
            $redirect($back);
        }
        if ($action === 'credit-note' && $method === 'POST') {
            $new = $app->creditNoteFrom($id);
            Session::flash('ok', 'Credit note started. Check the lines and the reason, then send it.');
            $redirect("/invoice/$new");
        }
        if ($action === 'xml') {
            $inv = $row['invoice'];
            header('Content-Type: application/xml; charset=utf-8');
            if (isset($_GET['download'])) {
                header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $inv->number) . '.xml"');
            }
            echo $app->xml($id);
            exit;
        }
        if ($action === '') {
            $rules = [];
            foreach ($app->validator->rules() as $r) {
                $rules[$r['id']] = $r;
            }
            echo $view->render('invoice', [
                'row' => $row, 'inv' => $row['invoice'], 'events' => $store->events($id), 'audit' => $store->auditLog($id, 50),
                'rules' => $rules, 'directoryBuyer' => $store->findBuyer($row['invoice']->buyer->name, $row['invoice']->buyer->trn),
                'xml' => $app->xml($id),
            ], ($row['invoice']->isCreditNote() ? 'Credit note ' : 'Invoice ') . $row['invoice']->number);
            exit;
        }
        $notFound();
    }

    // ---- buyer directory -----------------------------------------------------------------------------
    if ($path === '/buyers') {
        echo $view->render('buyers', ['buyers' => $store->buyers()], 'Buyer directory');
        exit;
    }
    if (preg_match('#^/buyers/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        $p = $store->buyer($id) ?? $notFound();
        if ($method === 'POST') {
            foreach ((array) ($_POST['buyer'] ?? []) as $k => $v) {
                if (property_exists($p, $k) && $k !== 'onPeppol') {
                    $p->$k = trim((string) $v);
                }
            }
            $p->trn = preg_replace('/\D/', '', $p->trn) ?? '';
            $store->updateBuyer($id, $p);
            $n = $app->reprocessAll();
            Session::flash('ok', "Buyer saved. Re-checked $n unsent invoices.");
            $redirect('/buyers');
        }
        echo $view->render('buyer', ['id' => $id, 'p' => $p], 'Buyer: ' . $p->name);
        exit;
    }

    // ---- other pages ------------------------------------------------------------------------------------
    if ($path === '/readiness') {
        echo $view->render('readiness', ['checks' => $app->readiness(), 'asp' => $app->asp->name(), 'gate' => $app->gate->name()], 'Readiness check');
        exit;
    }
    if ($path === '/rules') {
        echo $view->render('rules', ['rules' => $app->validator->rules(), 'version' => $app->validator->version()], 'Rules');
        exit;
    }
    if ($path === '/audit') {
        echo $view->render('audit', ['log' => $store->auditLog(null, 300)], 'Activity log');
        exit;
    }
    if ($path === '/refresh-all' && $method === 'POST') {
        $n = $app->refreshAll();
        Session::flash('ok', "Asked the provider about $n sent " . ($n === 1 ? 'invoice' : 'invoices') . '.');
        $redirect('/');
    }

    $notFound();
} catch (Throwable $e) {
    http_response_code(400);
    error_log((string) $e);
    echo $view->render('message', ['heading' => 'Something went wrong', 'text' => $e->getMessage()], 'Error');
}
