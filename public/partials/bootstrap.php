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

// Start session & initialize CSRF token before any HTML output (headers_sent)
SessionHelper::start();
CsrfProtection::getToken();

$baseDir = dirname(__DIR__, 2);
$loader = new ConfigLoader($baseDir);
$siteKey = $loader->resolveSiteKey();
$config = $loader->createSiteConfig($siteKey);

$access = new AccessControl($config);
$access->enforce();

$sites = $loader->getSites();
$siteLabel = $loader->getSiteLabel($siteKey);
$siteSuffix = $siteKey !== '' ? '?site=' . urlencode($siteKey) : '';
$siteParam = $siteKey !== '' ? '&site=' . urlencode($siteKey) : '';

$qwp = new QuickWP($config);
