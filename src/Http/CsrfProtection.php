<?php

namespace QuickWP\Http;

/**
 * Lightweight session-backed CSRF token protection for QuickWP web forms.
 */
class CsrfProtection
{
    public const FIELD_NAME = '_csrf_token';
    private const SESSION_KEY = 'quickwp_csrf_token';

    /**
     * Ensure PHP session is started in web environments.
     */
    public static function startSession(): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
            return;
        }

        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
        ]);
    }

    /**
     * Get the current CSRF token, generating one if not present.
     */
    public static function getToken(): string
    {
        self::startSession();

        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::SESSION_KEY];
    }

    /**
     * Render a hidden HTML input element containing the CSRF token.
     */
    public static function field(): string
    {
        $token = htmlspecialchars(self::getToken(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="' . self::FIELD_NAME . '" value="' . $token . '">';
    }

    /**
     * Validate a submitted CSRF token against the session token.
     */
    public static function validate(?string $submittedToken = null): bool
    {
        self::startSession();

        $expected = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($expected) || $expected === '') {
            return false;
        }

        $token = $submittedToken ?? ($_POST[self::FIELD_NAME] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($expected, $token);
    }

    /**
     * Enforce CSRF validation on state-changing requests.
     */
    public static function enforce(): void
    {
        if (!self::validate()) {
            http_response_code(403);
            echo 'Invalid or missing CSRF token.';
            exit;
        }
    }
}
