<?php

namespace QuickWP\I18n;

/**
 * Lightweight zero-dependency i18n translator backed by plain PHP array files (lang/{locale}.php).
 * Automatically falls back to the fallback locale (default: 'en') when a key is missing.
 */
class Translator
{
    private const SESSION_KEY = 'quickwp_lang';

    private string $langDir;
    private string $locale;
    private string $fallbackLocale;

    /** @var array<string, string> */
    private array $messages = [];

    /** @var array<string, string> */
    private array $fallbackMessages = [];

    public function __construct(string $langDir, string $locale = 'en', string $fallbackLocale = 'en')
    {
        $this->langDir = rtrim($langDir, '/\\');
        $this->fallbackLocale = self::sanitizeLocale($fallbackLocale) ?: 'en';
        $this->locale = self::sanitizeLocale($locale) ?: $this->fallbackLocale;

        $this->fallbackMessages = $this->loadFile($this->fallbackLocale);
        $this->messages = $this->locale === $this->fallbackLocale
            ? $this->fallbackMessages
            : $this->loadFile($this->locale);
    }

    /**
     * Resolve active locale from GET (?lang=ro), active session, or site config default.
     */
    public static function resolveLocale(string $langDir, string $defaultLocale = 'en'): string
    {
        $available = self::scanLocales($langDir);
        $default = self::sanitizeLocale($defaultLocale) ?: 'en';

        $requested = isset($_GET['lang']) && is_string($_GET['lang']) ? self::sanitizeLocale($_GET['lang']) : '';
        if ($requested !== '' && in_array($requested, $available, true)) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION[self::SESSION_KEY] = $requested;
            }
            return $requested;
        }

        $sessionLang = isset($_SESSION[self::SESSION_KEY]) && is_string($_SESSION[self::SESSION_KEY])
            ? self::sanitizeLocale($_SESSION[self::SESSION_KEY])
            : '';
        if ($sessionLang !== '' && in_array($sessionLang, $available, true)) {
            return $sessionLang;
        }

        return in_array($default, $available, true) ? $default : 'en';
    }

    /**
     * Translate a message key with optional :placeholder substitutions.
     *
     * @param array<string, string|int|float> $params
     */
    public function get(string $key, array $params = []): string
    {
        $text = $this->messages[$key] ?? $this->fallbackMessages[$key] ?? $key;

        if (!empty($params)) {
            $replace = [];
            foreach ($params as $name => $value) {
                $replace[':' . $name] = (string) $value;
            }
            $text = strtr($text, $replace);
        }

        return $text;
    }

    /**
     * Translate and HTML-escape a message key for safe template rendering.
     *
     * @param array<string, string|int|float> $params
     */
    public function e(string $key, array $params = []): string
    {
        return htmlspecialchars($this->get($key, $params), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Get the active locale code (e.g. 'en', 'ro').
     */
    public function getLocale(): string
    {
        return $this->locale;
    }

    /**
     * List all available locale codes in langDir.
     *
     * @return array<int, string>
     */
    public function getAvailableLocales(): array
    {
        return self::scanLocales($this->langDir);
    }

    /**
     * Scan a directory for available *.php translation files.
     *
     * @return array<int, string>
     */
    public static function scanLocales(string $langDir): array
    {
        $dir = rtrim($langDir, '/\\');
        if (!is_dir($dir)) {
            return ['en'];
        }

        $files = glob($dir . '/*.php');
        if (!is_array($files) || empty($files)) {
            return ['en'];
        }

        $locales = [];
        foreach ($files as $file) {
            $code = self::sanitizeLocale(basename($file, '.php'));
            if ($code !== '') {
                $locales[] = $code;
            }
        }
        sort($locales);

        return !empty($locales) ? $locales : ['en'];
    }

    /**
     * Sanitize locale code to prevent directory traversal.
     */
    public static function sanitizeLocale(string $locale): string
    {
        return preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($locale))) ?? '';
    }

    /**
     * Load a PHP array translation file safely.
     *
     * @return array<string, string>
     */
    private function loadFile(string $locale): array
    {
        $path = $this->langDir . '/' . $locale . '.php';
        if (!is_file($path)) {
            return [];
        }

        $data = require $path;
        if (!is_array($data)) {
            return [];
        }

        $clean = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && is_string($v)) {
                $clean[$k] = $v;
            }
        }

        return $clean;
    }
}
