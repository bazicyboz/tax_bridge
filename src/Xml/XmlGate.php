<?php

declare(strict_types=1);

namespace TaxBridge\Xml;

use TaxBridge\Validation\Finding;

/**
 * Final gate run on the generated XML (MVP spec, layer 5).
 * The production implementation runs the official PINT AE schematron; see README.
 */
interface XmlGate
{
    /** @return Finding[] */
    public function check(string $xml): array;

    public function name(): string;
}
