<?php

namespace QuickWP\Http;

use QuickWP\Config\SiteConfig;

/**
 * Handles access control for QuickWP tools (basic auth, token auth).
 */
class AccessControl
{
    private SiteConfig $config;

    public function __construct(SiteConfig $config)
    {
        $this->config = $config;
    }

    /**
     * Check access and terminate with error if unauthorized.
     */
    public function enforce(): void
    {
        $mode = $this->config->getAccessMode();

        if ($mode === 'basic') {
            $this->enforceBasicAuth();
        } elseif ($mode === 'token') {
            $this->enforceTokenAuth();
        }
        // 'none' mode = no access control
    }

    /**
     * Check if access is granted (non-terminating).
     */
    public function isGranted(): bool
    {
        $mode = $this->config->getAccessMode();

        if ($mode === 'basic') {
            return $this->checkBasicAuth();
        }

        if ($mode === 'token') {
            return $this->checkTokenAuth();
        }

        return true; // 'none' mode
    }

    /**
     * Enforce HTTP Basic Auth.
     */
    private function enforceBasicAuth(): void
    {
        if (!$this->checkBasicAuth()) {
            header('WWW-Authenticate: Basic realm="WP Quick Tools"');
            header('HTTP/1.0 401 Unauthorized');
            echo 'Authentication required.';
            exit;
        }
    }

    /**
     * Check HTTP Basic Auth credentials using constant-time comparison.
     */
    private function checkBasicAuth(): bool
    {
        $user = $_SERVER['PHP_AUTH_USER'] ?? null;
        $pass = $_SERVER['PHP_AUTH_PW'] ?? null;

        $expectedUser = (string) $this->config->get(SiteConfig::KEY_ACCESS_BASIC_USER, '');
        $expectedPass = (string) $this->config->get(SiteConfig::KEY_ACCESS_BASIC_PASSWORD, '');

        if (!is_string($user) || !is_string($pass) || $expectedUser === '' || $expectedPass === '') {
            return false;
        }

        return hash_equals($expectedUser, $user) && hash_equals($expectedPass, $pass);
    }

    /**
     * Enforce URL/header/session token auth.
     */
    private function enforceTokenAuth(): void
    {
        if (!$this->checkTokenAuth()) {
            http_response_code(403);
            echo 'Access denied.';
            exit;
        }
    }

    /**
     * Check token from GET, POST, X-QuickWP-Token header, or active session
     * using constant-time comparison.
     */
    private function checkTokenAuth(): bool
    {
        $expectedToken = (string) $this->config->get(SiteConfig::KEY_ACCESS_TOKEN, '');
        if ($expectedToken === '') {
            return false;
        }

        $this->ensureSessionStarted();

        $provided = $_GET['token']
            ?? $_POST['token']
            ?? $_SERVER['HTTP_X_QUICKWP_TOKEN']
            ?? ($_SESSION['quickwp_access_token'] ?? '');

        if (!is_string($provided) || $provided === '') {
            return false;
        }

        if (hash_equals($expectedToken, $provided)) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['quickwp_access_token'] = $expectedToken;
            }
            return true;
        }

        return false;
    }

    /**
     * Start PHP session safely when running in a web context.
     */
    private function ensureSessionStarted(): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
            return;
        }

        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
        ]);
    }
}
