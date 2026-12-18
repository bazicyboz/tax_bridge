<?php

declare(strict_types=1);

namespace TaxBridge\Web;

/** Tiny template renderer: plain PHP views inside one layout, everything escaped with h(). */
final class View
{
    public function __construct(private readonly string $dir)
    {
    }

    public function render(string $view, array $vars = [], string $title = 'tax-bridge'): string
    {
        $vars['csrf'] = Session::csrf();
        $vars['flash'] = Session::takeFlash();
        extract($vars, EXTR_SKIP);
        ob_start();
        require $this->dir . '/' . $view . '.php';
        $content = (string) ob_get_clean();
        ob_start();
        require $this->dir . '/layout.php';
        return (string) ob_get_clean();
    }
}
