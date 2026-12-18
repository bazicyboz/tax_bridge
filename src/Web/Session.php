<?php

declare(strict_types=1);

namespace TaxBridge\Web;

final class Session
{
    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
        }
    }

    public static function csrf(): string
    {
        self::start();
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
    }

    public static function checkCsrf(?string $token): bool
    {
        return is_string($token) && hash_equals(self::csrf(), $token);
    }

    public static function flash(string $type, string $message): void
    {
        self::start();
        $_SESSION['flash'][] = [$type, $message];
    }

    public static function takeFlash(): array
    {
        self::start();
        $f = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $f;
    }
}
