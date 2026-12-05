<?php
/**
 * QuickWP v2 - Main Entry Point
 * 
 * Modern class-based front controller for WordPress Quick Tools.
 */

require_once __DIR__ . '/partials/bootstrap.php';

use QuickWP\Http\CsrfProtection;

$healthCheck = null;
if (isset($_GET['check']) && $_GET['check'] === '1') {
    $healthCheck = $qwp->health()->check();
}
$checkUrl = 'index.php?check=1' . $siteParam;

$aiResult = null;
$aiError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ai_concierge') {
    if (!CsrfProtection::validate()) {
        $aiError = 'Invalid or expired security token (CSRF). Please refresh and try again.';
    } else {
        $prompt = trim((string) ($_POST['ai_prompt'] ?? ''));
        $aiType = ($_POST['ai_type'] ?? 'post') === 'page' ? 'page' : 'post';
        $aiLang = trim((string) ($_POST['ai_lang'] ?? 'auto'));
        $aiUrl = trim((string) ($_POST['ai_source_url'] ?? ''));

        $res = $qwp->ai()->draftFromPrompt($prompt, [
            'type' => $aiType,
            'language' => $aiLang,
            'source_url' => $aiUrl,
            'create_draft' => true,
        ]);

        if (!empty($res['ok'])) {
            $aiResult = $res;
        } else {
            $aiError = (string) ($res['error'] ?? 'AI Concierge request failed.');
        }
    }
}
$aiConfigured = $config->isAiConfigured();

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
    <h1>QuickWP <span class="version-badge">v3</span></h1>
    <p class="subtitle">WordPress REST API Toolkit</p>

    <!-- AI Concierge Command Bar (Text + Voice, Draft-First) -->
    <div style="margin-bottom: 18px; padding: 14px; border-radius: var(--radius); background: #f0f7fc; border: 1px solid #c3ddf0;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
            <strong style="font-size: 0.95rem; color: var(--primary);">AI Concierge (Draft-First)</strong>
            <span style="font-size: 0.78rem; color: var(--text-muted);">
                <?= $aiConfigured ? htmlspecialchars(strtoupper($config->getAiProvider()) . ' · ' . $config->getAiModel(), ENT_QUOTES, 'UTF-8') : 'Not configured' ?>
            </span>
        </div>

        <?php if ($aiError): ?>
            <div style="margin-bottom: 10px; padding: 8px 10px; border-radius: 4px; background: #f8d7da; color: #721c24; font-size: 0.85rem;">
                <?= htmlspecialchars($aiError, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if (is_array($aiResult)): ?>
            <?php
            $draftId = (int) ($aiResult['id'] ?? 0);
            $draftType = (string) ($aiResult['type'] ?? 'post');
            $draftTitle = (string) ($aiResult['draft']['title'] ?? 'Untitled');
            $editUrl = 'quick-edit.php?action=load&item_type=' . urlencode($draftType) . '&item_id=' . $draftId . $siteParam;
            ?>
            <div style="margin-bottom: 10px; padding: 10px 12px; border-radius: 4px; background: #d4edda; color: #155724; font-size: 0.88rem;">
                Draft #<?= $draftId ?> created: <strong><?= htmlspecialchars($draftTitle, ENT_QUOTES, 'UTF-8') ?></strong>
                <div style="margin-top: 6px;">
                    <a href="<?= htmlspecialchars($editUrl, ENT_QUOTES, 'UTF-8') ?>" style="display: inline-block; padding: 5px 10px; border-radius: 4px; background: #155724; color: #fff; text-decoration: none; font-weight: 600; font-size: 0.82rem;">Open Draft in Editor &rarr;</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($aiConfigured): ?>
            <form method="post" id="ai-concierge-form">
                <?= CsrfProtection::field() ?>
                <input type="hidden" name="action" value="ai_concierge">
                <?php if ($siteKey !== ''): ?>
                    <input type="hidden" name="site" value="<?= htmlspecialchars($siteKey, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <div style="display: flex; gap: 6px; margin-bottom: 8px;">
                    <input type="text" id="ai_prompt" name="ai_prompt" required
                           placeholder="Ex: Fă un rezumat în română despre... / Write a post about..."
                           value="<?= htmlspecialchars($_POST['ai_prompt'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                           style="flex: 1; padding: 8px 10px; border: 1px solid #c3ddf0; border-radius: 4px; font-size: 0.9rem;">
                    <button type="button" id="ai-voice-btn" title="Dictare vocală (Web Speech API)"
                            style="padding: 8px 11px; border: 1px solid #c3ddf0; border-radius: 4px; background: #fff; cursor: pointer; font-size: 0.95rem;">🎤</button>
                </div>
                <div style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                    <input type="url" name="ai_source_url" placeholder="Optional URL to summarize..."
                           value="<?= htmlspecialchars($_POST['ai_source_url'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                           style="flex: 1; min-width: 160px; padding: 6px 8px; border: 1px solid #c3ddf0; border-radius: 4px; font-size: 0.82rem;">
                    <select name="ai_lang" id="ai_lang" style="padding: 6px 8px; border: 1px solid #c3ddf0; border-radius: 4px; font-size: 0.82rem;">
                        <option value="auto">Lang: Auto</option>
                        <option value="ro">RO</option>
                        <option value="en">EN</option>
                        <option value="de">DE</option>
                        <option value="fr">FR</option>
                        <option value="es">ES</option>
                    </select>
                    <select name="ai_type" style="padding: 6px 8px; border: 1px solid #c3ddf0; border-radius: 4px; font-size: 0.82rem;">
                        <option value="post">Post</option>
                        <option value="page">Page</option>
                    </select>
                    <button type="submit" style="padding: 7px 14px; border: none; border-radius: 4px; background: var(--primary); color: #fff; font-weight: 600; font-size: 0.85rem; cursor: pointer;">Create Draft</button>
                </div>
            </form>
            <script>
            (function () {
                var btn = document.getElementById('ai-voice-btn');
                var input = document.getElementById('ai_prompt');
                var langSel = document.getElementById('ai_lang');
                var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
                if (!btn || !input || !SR) {
                    if (btn) btn.style.display = 'none';
                    return;
                }
                var rec = new SR();
                rec.interimResults = false;
                rec.maxAlternatives = 1;
                var listening = false;
                btn.addEventListener('click', function () {
                    if (listening) { rec.stop(); return; }
                    var langMap = { ro: 'ro-RO', en: 'en-US', de: 'de-DE', fr: 'fr-FR', es: 'es-ES' };
                    rec.lang = langMap[langSel ? langSel.value : ''] || navigator.language || 'ro-RO';
                    listening = true;
                    btn.textContent = '⏹';
                    rec.start();
                });
                rec.onresult = function (e) {
                    var transcript = e.results[0][0].transcript;
                    input.value = input.value ? (input.value + ' ' + transcript) : transcript;
                };
                rec.onend = function () { listening = false; btn.textContent = '🎤'; };
                rec.onerror = function () { listening = false; btn.textContent = '🎤'; };
            })();
            </script>
        <?php else: ?>
            <p style="margin: 0; font-size: 0.82rem; color: var(--text-muted);">
                Set <code>ai_provider</code> (<code>gemini</code>, <code>openai</code>, or <code>ollama</code>) and <code>ai_api_key</code> in <code>quick-config.php</code> to enable multilingual voice/text drafting.
            </p>
        <?php endif; ?>
    </div>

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
