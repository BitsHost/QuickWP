<?php
/**
 * QuickWP - Shared Web Controller Bootstrap
 *
 * Initializes ConfigLoader, resolves active site, enforces AccessControl,
 * and prepares common template variables ($loader, $siteKey, $config, $sites,
 * $siteLabel, $siteSuffix, $siteParam, $qwp).
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use QuickWP\QuickWP;
use QuickWP\Config\ConfigLoader;
use QuickWP\Http\AccessControl;
use QuickWP\Http\CsrfProtection;
use QuickWP\Http\SessionHelper;
use QuickWP\I18n\Translator;

// Start session & initialize CSRF token before any HTML output (headers_sent)
SessionHelper::start();
CsrfProtection::getToken();

$baseDir = dirname(__DIR__, 2);
$loader = new ConfigLoader($baseDir);
$siteKey = $loader->resolveSiteKey();
$config = $loader->createSiteConfig($siteKey);

$access = new AccessControl($config);
$access->enforce();

// Initialize i18n translator (GET ?lang= -> session -> config 'locale' -> 'en')
$langDir = $baseDir . '/lang';
$locale = Translator::resolveLocale($langDir, $config->getLocale());
$t = new Translator($langDir, $locale);
$availableLocales = $t->getAvailableLocales();
$editorLabels = [
    'write' => $t->get('editor.write'),
    'split' => $t->get('editor.split'),
    'preview' => $t->get('editor.preview'),
    'words' => $t->get('editor.words'),
    'chars' => $t->get('editor.chars'),
    'min_read' => $t->get('editor.min_read'),
    'ctrl_s' => $t->get('editor.ctrl_s'),
    'select_media' => $t->get('editor.select_media'),
    'search_media' => $t->get('editor.search_media'),
    'loading_media' => $t->get('editor.loading_media'),
    'no_media' => $t->get('editor.no_media'),
    'prev' => $t->get('editor.prev'),
    'next' => $t->get('editor.next'),
    'search' => $t->get('common.search'),
];

$sites = $loader->getSites();
$siteLabel = $loader->getSiteLabel($siteKey);
$siteSuffix = $siteKey !== '' ? '?site=' . urlencode($siteKey) : '';
$siteParam = $siteKey !== '' ? '&site=' . urlencode($siteKey) : '';

$qwp = new QuickWP($config);
