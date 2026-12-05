<?php
/**
 * QuickWP - Shared Layout Header & Navigation
 *
 * Expected variables before including:
 *   $pageTitle      (string) - HTML <title> prefix
 *   $heading        (string) - H1 heading text (defaults to $pageTitle)
 *   $activeNav      (string) - Active nav key: home|post|page|media|cpt|taxonomy|edit|list
 *   $siteSuffix     (string) - Query suffix like ?site=key or ''
 *   $containerClass (string, optional) - Extra class on .container (e.g. 'wide')
 *   $extraHead      (string, optional) - Extra HTML/CSS inside <head>
 *   $showNav        (bool, optional)   - Show top nav bar (default: true)
 *   $showSwitcher   (bool, optional)   - Include site-switcher partial (default: true)
 */

$pageTitle = $pageTitle ?? 'QuickWP';
$heading = $heading ?? $pageTitle;
$activeNav = $activeNav ?? '';
$containerClass = isset($containerClass) && $containerClass !== '' ? 'container ' . $containerClass : 'container';
$showNav = $showNav ?? true;
$showSwitcher = $showSwitcher ?? true;
$extraHead = $extraHead ?? '';

$navItems = [
    'home'     => ['url' => 'index.php', 'label' => $t->get('nav.home')],
    'post'     => ['url' => 'quick-post.php', 'label' => $t->get('nav.post')],
    'page'     => ['url' => 'quick-page.php', 'label' => $t->get('nav.page')],
    'media'    => ['url' => 'quick-media.php', 'label' => $t->get('nav.media')],
    'cpt'      => ['url' => 'quick-cpt.php', 'label' => $t->get('nav.cpt')],
    'taxonomy' => ['url' => 'quick-taxonomy.php', 'label' => $t->get('nav.taxonomy')],
    'menus'    => ['url' => 'quick-menus.php', 'label' => $t->get('nav.menus')],
    'comments' => ['url' => 'quick-comments.php', 'label' => $t->get('nav.comments')],
    'edit'     => ['url' => 'quick-edit.php', 'label' => $t->get('nav.edit')],
    'drafts'   => ['url' => 'quick-list.php?status=draft', 'label' => $t->get('nav.drafts')],
    'list'     => ['url' => 'quick-list.php', 'label' => $t->get('nav.browse')],
];

// Build language switcher URLs preserving current query params
$langSwitchParams = $_GET;
unset($langSwitchParams['lang']);
$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
?><!DOCTYPE html>
<html lang="<?= htmlspecialchars($locale ?? 'en', ENT_QUOTES, 'UTF-8') ?>">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> - QuickWP</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="assets/style.css">
    <?= $extraHead ?>
</head>
<body>
<div class="<?= htmlspecialchars($containerClass, ENT_QUOTES, 'UTF-8') ?>">
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
        <?php if ($heading !== ''): ?>
            <h1 style="margin: 0 0 12px;"><?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?></h1>
        <?php endif; ?>
        <?php if (!empty($availableLocales) && count($availableLocales) > 1): ?>
            <div style="display: flex; gap: 4px; align-items: center; margin-bottom: 12px; font-size: 0.8rem;">
                <?php foreach ($availableLocales as $loc): ?>
                    <?php
                    $qs = http_build_query(array_merge($langSwitchParams, ['lang' => $loc]));
                    $isActiveLoc = ($locale ?? 'en') === $loc;
                    ?>
                    <a href="<?= htmlspecialchars($currentScript . '?' . $qs, ENT_QUOTES, 'UTF-8') ?>"
                       style="padding: 3px 7px; border-radius: 4px; text-decoration: none; font-weight: 600; <?= $isActiveLoc ? 'background: var(--primary); color: #fff;' : 'background: #e5f2fa; color: var(--primary);' ?>">
                        <?= htmlspecialchars(strtoupper($loc), ENT_QUOTES, 'UTF-8') ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($showNav): ?>
        <nav class="nav">
            <?php foreach ($navItems as $key => $item): ?>
                <?php
                $navHref = strpos($item['url'], '?') !== false
                    ? $item['url'] . ($siteParam ?? '')
                    : $item['url'] . $siteSuffix;
                ?>
                <a href="<?= htmlspecialchars($navHref, ENT_QUOTES, 'UTF-8') ?>"<?= $activeNav === $key ? ' class="active"' : '' ?>>
                    <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <?php if ($showSwitcher): ?>
        <?php include __DIR__ . '/site-switcher.php'; ?>
    <?php endif; ?>
