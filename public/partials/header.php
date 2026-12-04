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
    'home'     => ['url' => 'index.php', 'label' => 'Home'],
    'post'     => ['url' => 'quick-post.php', 'label' => 'Post'],
    'page'     => ['url' => 'quick-page.php', 'label' => 'Page'],
    'media'    => ['url' => 'quick-media.php', 'label' => 'Media'],
    'cpt'      => ['url' => 'quick-cpt.php', 'label' => 'CPT'],
    'taxonomy' => ['url' => 'quick-taxonomy.php', 'label' => 'Taxonomy'],
    'menus'    => ['url' => 'quick-menus.php', 'label' => 'Menus'],
    'comments' => ['url' => 'quick-comments.php', 'label' => 'Comments'],
    'edit'     => ['url' => 'quick-edit.php', 'label' => 'Edit'],
    'list'     => ['url' => 'quick-list.php', 'label' => 'Browse'],
];
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> - QuickWP</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="assets/style.css">
    <?= $extraHead ?>
</head>
<body>
<div class="<?= htmlspecialchars($containerClass, ENT_QUOTES, 'UTF-8') ?>">
    <?php if ($heading !== ''): ?>
        <h1><?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?></h1>
    <?php endif; ?>

    <?php if ($showNav): ?>
        <nav class="nav">
            <?php foreach ($navItems as $key => $item): ?>
                <a href="<?= $item['url'] . $siteSuffix ?>"<?= $activeNav === $key ? ' class="active"' : '' ?>>
                    <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <?php if ($showSwitcher): ?>
        <?php include __DIR__ . '/site-switcher.php'; ?>
    <?php endif; ?>
