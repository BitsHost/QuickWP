<?php
/**
 * QuickWP v2 - Main Entry Point
 * 
 * Modern class-based front controller for WordPress Quick Tools.
 */

require_once __DIR__ . '/partials/bootstrap.php';

$healthCheck = null;
if (isset($_GET['check']) && $_GET['check'] === '1') {
    $healthCheck = $qwp->health()->check();
}
$checkUrl = 'index.php?check=1' . $siteParam;

?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>QuickWP - WordPress Quick Tools</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        :root {
            --primary: #0073aa;
            --primary-hover: #006298;
            --bg: #f5f5f5;
            --card-bg: #fff;
            --text: #333;
            --text-muted: #666;
            --border: #ddd;
            --success: #46b450;
            --radius: 8px;
        }
        * { box-sizing: border-box; }
        body { 
            font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; 
            margin: 0; 
            padding: 20px; 
            background: var(--bg); 
            color: var(--text);
        }
        .container { 
            max-width: 600px; 
            margin: 0 auto; 
            background: var(--card-bg); 
            padding: 24px 26px; 
            border-radius: var(--radius); 
            box-shadow: 0 2px 6px rgba(0,0,0,0.08); 
        }
        h1 { 
            font-size: 1.5rem; 
            margin: 0 0 8px; 
            text-align: center;
        }
        .subtitle {
            text-align: center;
            color: var(--text-muted);
            margin: 0 0 20px;
        }
        .version-badge {
            display: inline-block;
            background: var(--success);
            color: #fff;
            font-size: 0.7rem;
            padding: 2px 6px;
            border-radius: 10px;
            vertical-align: middle;
            margin-left: 8px;
        }
        .site-select { 
            text-align: center;
            margin-bottom: 20px; 
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border);
        }
        .site-select form { 
            display: inline-flex; 
            align-items: center; 
            gap: 8px; 
        }
        .site-select select { 
            padding: 6px 10px; 
            border: 1px solid var(--border);
            border-radius: 4px;
            font-size: 0.95rem;
        }
        .actions { 
            display: flex; 
            flex-direction: column; 
            gap: 12px; 
        }
        a.button { 
            display: block; 
            padding: 14px 16px; 
            border-radius: var(--radius); 
            text-decoration: none; 
            color: #fff; 
            background: var(--primary); 
            font-weight: 600; 
            text-align: center;
            transition: background 0.2s;
        }
        a.button:hover { 
            background: var(--primary-hover); 
        }
        .button-group {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }
        @media (max-width: 500px) {
            .button-group {
                grid-template-columns: 1fr;
            }
        }
        small { 
            display: block; 
            margin-top: 20px; 
            color: var(--text-muted); 
            text-align: center;
            font-size: 0.85rem;
        }
        .footer-links {
            margin-top: 16px;
            text-align: center;
            font-size: 0.85rem;
        }
        .footer-links a {
            color: var(--primary);
            text-decoration: none;
        }
        .footer-links a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
<div class="container">
    <h1>QuickWP <span class="version-badge">v2</span></h1>
    <p class="subtitle">WordPress REST API Tools</p>

    <?php if (!empty($sites)): ?>
        <div class="site-select">
            <form method="get">
                <label for="site">Site:</label>
                <select id="site" name="site" onchange="this.form.submit()">
                    <?php foreach ($sites as $key => $site): ?>
                        <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" <?= ($key === $siteKey) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($site['label'] ?? $key, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit">Switch</button></noscript>
            </form>
        </div>
    <?php endif; ?>

    <div class="actions">
        <div class="button-group">
            <a class="button" href="quick-post.php<?= $siteSuffix ?>">Create Post</a>
            <a class="button" href="quick-page.php<?= $siteSuffix ?>">Create Page</a>
        </div>
        <a class="button" href="quick-media.php<?= $siteSuffix ?>">Media Upload &amp; Library</a>
        <div class="button-group">
            <a class="button" href="quick-cpt.php<?= $siteSuffix ?>">Custom Post Type</a>
            <a class="button" href="quick-taxonomy.php<?= $siteSuffix ?>">Categories / Tags</a>
        </div>
        <div class="button-group">
            <a class="button" href="quick-menus.php<?= $siteSuffix ?>">Manage Menus</a>
            <a class="button" href="quick-comments.php<?= $siteSuffix ?>">Moderate Comments</a>
        </div>
        <div class="button-group">
            <a class="button" href="quick-edit.php<?= $siteSuffix ?>">Quick Edit</a>
            <a class="button" href="quick-list.php<?= $siteSuffix ?>">Browse Content</a>
        </div>
    </div>

    <div style="margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--border); text-align: center;">
        <a href="<?= htmlspecialchars($checkUrl, ENT_QUOTES, 'UTF-8') ?>" style="display: inline-block; padding: 8px 14px; border-radius: 6px; background: #e5f2fa; color: var(--primary); text-decoration: none; font-size: 0.9rem; font-weight: 600;">
            Check Site Connection &amp; Auth
        </a>

        <?php if ($healthCheck !== null): ?>
            <div style="margin-top: 12px; padding: 12px 14px; border-radius: 6px; text-align: left; font-size: 0.9rem; background: <?= $healthCheck['ok'] ? '#d4edda' : '#f8d7da' ?>; color: <?= $healthCheck['ok'] ? '#155724' : '#721c24' ?>;">
                <strong><?= $healthCheck['ok'] ? 'Connected & Authenticated' : 'Connection Check Failed' ?></strong>
                (<?= (int) $healthCheck['latency_ms'] ?> ms)<br>
                <?php if (!empty($healthCheck['site'])): ?>
                    Site: <strong><?= htmlspecialchars($healthCheck['site']['name'] ?: $healthCheck['site']['url'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                <?php endif; ?>
                <?php if (!empty($healthCheck['user'])): ?>
                    User: <strong><?= htmlspecialchars($healthCheck['user']['name'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <?php if (!empty($healthCheck['user']['roles'])): ?>
                        (<?= htmlspecialchars(implode(', ', $healthCheck['user']['roles']), ENT_QUOTES, 'UTF-8') ?>)
                    <?php endif; ?>
                <?php elseif (!empty($healthCheck['error'])): ?>
                    Error: <?= htmlspecialchars((string) $healthCheck['error'], ENT_QUOTES, 'UTF-8') ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <small>Configure in <code>quick-config.php</code> and <code>quick-sites.php</code></small>
    
    <div class="footer-links">
        <a href="../README.md">Documentation</a>
    </div>
</div>
</body>
</html>
