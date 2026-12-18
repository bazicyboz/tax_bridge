<?php

declare(strict_types=1);

/**
 * Wires the app together. The only place that names concrete classes:
 * swap MockAspAdapter for a real partner adapter, or StructuralGate for the
 * official schematron validator service, here.
 */

use TaxBridge\App\Workflow;
use TaxBridge\Provider\MockAspAdapter;
use TaxBridge\Storage\Store;
use TaxBridge\Xml\StructuralGate;

require __DIR__ . '/vendor/autoload.php';

return (static function (): Workflow {
    $data = getenv('TAX_BRIDGE_DATA') ?: __DIR__ . '/data';
    if (!is_dir($data)) {
        mkdir($data, 0775, true);
    }
    if (!is_file("$data/mock-peppol-directory.json")) {
        copy(__DIR__ . '/samples/mock-peppol-directory.json', "$data/mock-peppol-directory.json");
    }
    return new Workflow(
        store: new Store("$data/tax-bridge.sqlite"),
        asp: new MockAspAdapter("$data/mock-asp"),
        gate: new StructuralGate(),
    );
})();
