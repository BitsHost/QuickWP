<?php
/**
 * QuickWP v2 - Create Post Controller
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
    $categories = trim($_POST['categories'] ?? '');
    $tags = trim($_POST['tags'] ?? '');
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
        if ($categories !== '') $data['categories'] = $categories;
        if ($tags !== '') $data['tags'] = $tags;
        if ($featuredMedia > 0) $data['featured_media'] = $featuredMedia;
        if ($template !== '') $data['template'] = $template;

        $result = $qwp->posts()->create($data);

        if (QuickWP::isSuccess($result)) {
            $postId = QuickWP::getId($result);
            $postLink = QuickWP::getLink($result);

            if ($postLink) {
                $message = 'Post created: <a href="' . htmlspecialchars($postLink, ENT_QUOTES, 'UTF-8') . '" target="_blank">View Post</a>';
            } elseif ($postId) {
                $message = 'Post created. ID: ' . $postId;
            } else {
                $message = 'Post created successfully.';
            }
        } else {
            $error = 'Error: ' . QuickWP::getError($result);
        }
    }
    }
}

$pageTitle = 'Create Post';
$heading = 'Create Post';
$activeNav = 'post';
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

        <div class="row">
            <div>
                <label for="categories">Categories</label>
                <div id="categories-picker" class="picker-container">
                    <small class="picker-empty">Loading categories...</small>
                </div>
                <input type="text" id="categories" name="categories" placeholder="e.g. 1, 5, 12" value="<?= htmlspecialchars($_POST['categories'] ?? '') ?>">
                <p class="hint">Select above or enter comma-separated IDs</p>
            </div>
            <div>
                <label for="tags">Tags</label>
                <div id="tags-picker" class="picker-container">
                    <small class="picker-empty">Loading tags...</small>
                </div>
                <input type="text" id="tags" name="tags" placeholder="e.g. 3, 7" value="<?= htmlspecialchars($_POST['tags'] ?? '') ?>">
                <p class="hint">Select above or enter comma-separated IDs</p>
            </div>
        </div>

        <div class="row">
            <div>
                <label for="featured_media">Featured Image (Media ID)</label>
                <input type="number" id="featured_media" name="featured_media" min="0" value="<?= (int)($_POST['featured_media'] ?? 0) ?>">
                <p class="hint">Enter media ID from <a href="quick-media.php<?= $siteSuffix ?>">Media Upload</a> or leave 0</p>
            </div>
            <div>
                <label for="template">Post Template</label>
                <?php 
                // Fetch templates dynamically from WordPress (with config fallback)
                $postTemplates = $qwp->templates()->getPostTemplates();
                $selectedTemplate = $_POST['template'] ?? '';
                if (!empty($postTemplates)): ?>
                    <select id="template" name="template">
                        <?php foreach ($postTemplates as $file => $name): ?>
                            <option value="<?= htmlspecialchars($file) ?>" <?= $selectedTemplate === $file ? 'selected' : '' ?>>
                                <?= htmlspecialchars($name) ?>
                            </option>
                        <?php endforeach; ?>
                        <option value="__custom__" <?= ($selectedTemplate !== '' && !isset($postTemplates[$selectedTemplate])) ? 'selected' : '' ?>>Custom...</option>
                    </select>
                    <input type="text" id="template_custom" name="template_custom" placeholder="e.g. single-custom.php" 
                           value="<?= ($selectedTemplate !== '' && !isset($postTemplates[$selectedTemplate])) ? htmlspecialchars($selectedTemplate) : '' ?>"
                           style="margin-top: 6px; <?= ($selectedTemplate === '' || isset($postTemplates[$selectedTemplate])) ? 'display: none;' : '' ?>">
                    <p class="hint">Post templates require theme support (WP 4.7+)</p>
                <?php else: ?>
                    <input type="text" id="template" name="template" placeholder="e.g. single-full.php" value="<?= htmlspecialchars($selectedTemplate) ?>">
                    <p class="hint">Optional - requires theme support</p>
                <?php endif; ?>
            </div>
        </div>

        <button type="submit">Create Post</button>
    </form>
</div>

<script>
TaxonomyPicker.init({
    categoriesEndpoint: <?= json_encode($config->getCategoriesEndpoint()) ?>,
    tagsEndpoint: <?= json_encode($config->getTagsEndpoint()) ?>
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
