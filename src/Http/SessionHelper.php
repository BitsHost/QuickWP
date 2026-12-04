<?php

namespace QuickWP\Http;

/**
 * Unified, secure PHP session initialization for QuickWP web components.
 */
class SessionHelper
{
    /**
     * Detect whether the current request is served over HTTPS.
     */
    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }

        if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
            return true;
        }

        if (
            !empty($_SERVER['HTTP_X_FORWARDED_PROTO'])
            && strtolower(trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https'
        ) {
            return true;
        }

        return false;
    }

    /**
     * Start PHP session with secure cookie defaults when running in a web context.
     */
    public static function start(): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
            return;
        }

        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => self::isHttps(),
        ]);
    }
}
