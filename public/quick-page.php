<?php
/**
 * QuickWP v2 - Create Page Controller
 */

require_once __DIR__ . '/partials/bootstrap.php';

use QuickWP\QuickWP;
use QuickWP\Http\CsrfProtection;

$message = null;
$error = null;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!CsrfProtection::validate()) {
        $error = 'Invalid or expired security token (CSRF). Please refresh and try again.';
    } else {
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $excerpt = trim($_POST['excerpt'] ?? '');
    $status = $_POST['status'] ?? 'draft';
    $slug = trim($_POST['slug'] ?? '');
    $parent = (int)($_POST['parent_id'] ?? 0);
    $menuOrder = (int)($_POST['menu_order'] ?? 0);
    $featuredMedia = (int)($_POST['featured_media'] ?? 0);
    
    // Handle template (dropdown + custom input)
    $template = trim($_POST['template'] ?? '');
    if ($template === '__custom__') {
        $template = trim($_POST['template_custom'] ?? '');
    }

    if ($title === '' || $content === '') {
        $error = 'Title and Content are required.';
    } else {
        $data = [
            'title' => $title,
            'content' => $content,
            'status' => $status,
        ];

        if ($excerpt !== '') $data['excerpt'] = $excerpt;
        if ($slug !== '') $data['slug'] = $slug;
        if ($parent > 0) $data['parent'] = $parent;
        if ($menuOrder > 0) $data['menu_order'] = $menuOrder;
        if ($template !== '') $data['template'] = $template;
        if ($featuredMedia > 0) $data['featured_media'] = $featuredMedia;

        $result = $qwp->pages()->create($data);

        if (QuickWP::isSuccess($result)) {
            $pageId = QuickWP::getId($result);
            $pageLink = QuickWP::getLink($result);

            if ($pageLink) {
                $message = 'Page created: <a href="' . htmlspecialchars($pageLink, ENT_QUOTES, 'UTF-8') . '" target="_blank">View Page</a>';
            } elseif ($pageId) {
                $message = 'Page created. ID: ' . $pageId;
            } else {
                $message = 'Page created successfully.';
            }
        } else {
            $error = 'Error: ' . QuickWP::getError($result);
        }
    }
    }
}

$pageTitle = 'Create Page';
$heading = 'Create Page';
$activeNav = 'page';
$extraHead = '<script src="assets/taxonomy-picker.js"></script>';
require __DIR__ . '/partials/header.php';
?>

    <?php if ($message): ?>
        <div class="message success"><?= $message ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post">
        <?= CsrfProtection::field() ?>
        <?php if ($siteKey !== ''): ?>
            <input type="hidden" name="site" value="<?= htmlspecialchars($siteKey) ?>">
        <?php endif; ?>

        <label for="title">Title *</label>
        <input type="text" id="title" name="title" required value="<?= htmlspecialchars($_POST['title'] ?? '') ?>">

        <label for="content">Content *</label>
        <textarea id="content" name="content" required><?= htmlspecialchars($_POST['content'] ?? '') ?></textarea>

        <label for="excerpt">Excerpt</label>
        <textarea id="excerpt" name="excerpt" style="min-height: 80px;"><?= htmlspecialchars($_POST['excerpt'] ?? '') ?></textarea>

        <div class="row">
            <div>
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="draft" <?= ($_POST['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option>
                    <option value="publish" <?= ($_POST['status'] ?? '') === 'publish' ? 'selected' : '' ?>>Publish</option>
                    <option value="pending" <?= ($_POST['status'] ?? '') === 'pending' ? 'selected' : '' ?>>Pending Review</option>
                    <option value="private" <?= ($_POST['status'] ?? '') === 'private' ? 'selected' : '' ?>>Private</option>
                </select>
            </div>
            <div>
                <label for="slug">Slug (optional)</label>
                <input type="text" id="slug" name="slug" value="<?= htmlspecialchars($_POST['slug'] ?? '') ?>">
            </div>
        </div>

        <div class="row-3">
            <div>
                <label for="parent_id">Parent Page</label>
                <div id="parent-picker" class="picker-container">
                    <small class="picker-empty">Loading pages...</small>
                </div>
                <input type="number" id="parent_id" name="parent_id" min="0" value="<?= htmlspecialchars($_POST['parent_id'] ?? '0') ?>">
                <p class="hint">Select above or enter ID (0 = no parent)</p>
            </div>
            <div>
                <label for="menu_order">Menu Order</label>
                <input type="number" id="menu_order" name="menu_order" min="0" value="<?= htmlspecialchars($_POST['menu_order'] ?? '0') ?>">
            </div>
            <div>
                <label for="template">Page Template</label>
                <?php 
                // Fetch templates dynamically from WordPress (with config fallback)
                $pageTemplates = $qwp->templates()->getPageTemplates();
                $selectedTemplate = $_POST['template'] ?? '';
                if (!empty($pageTemplates)): ?>
                    <select id="template" name="template">
                        <?php foreach ($pageTemplates as $file => $name): ?>
                            <option value="<?= htmlspecialchars($file) ?>" <?= $selectedTemplate === $file ? 'selected' : '' ?>>
                                <?= htmlspecialchars($name) ?>
                            </option>
                        <?php endforeach; ?>
                        <option value="__custom__" <?= ($selectedTemplate !== '' && !isset($pageTemplates[$selectedTemplate])) ? 'selected' : '' ?>>Custom...</option>
                    </select>
                    <input type="text" id="template_custom" name="template_custom" placeholder="e.g. my-template.php" 
                           value="<?= ($selectedTemplate !== '' && !isset($pageTemplates[$selectedTemplate])) ? htmlspecialchars($selectedTemplate) : '' ?>"
                           style="margin-top: 6px; <?= ($selectedTemplate === '' || isset($pageTemplates[$selectedTemplate])) ? 'display: none;' : '' ?>">
                <?php else: ?>
                    <input type="text" id="template" name="template" placeholder="e.g. template-full.php" value="<?= htmlspecialchars($selectedTemplate) ?>">
                <?php endif; ?>
            </div>
        </div>

        <div class="row">
            <div>
                <label for="featured_media">Featured Image (Media ID)</label>
                <input type="number" id="featured_media" name="featured_media" min="0" value="<?= (int)($_POST['featured_media'] ?? 0) ?>">
                <p class="hint">Enter media ID from <a href="quick-media.php<?= $siteSuffix ?>">Media Upload</a> or leave 0</p>
            </div>
            <div></div>
        </div>

        <button type="submit">Create Page</button>
    </form>
</div>

<script>
TaxonomyPicker.init({
    pagesEndpoint: <?= json_encode($config->getPagesEndpoint()) ?>
});

// Template dropdown toggle
(function() {
    const templateSelect = document.getElementById('template');
    const templateCustom = document.getElementById('template_custom');
    
    if (templateSelect && templateSelect.tagName === 'SELECT' && templateCustom) {
        templateSelect.addEventListener('change', function() {
            if (this.value === '__custom__') {
                templateCustom.style.display = '';
                templateCustom.focus();
            } else {
                templateCustom.style.display = 'none';
                templateCustom.value = '';
            }
        });
    }
})();
</script>
</body>
</html>
