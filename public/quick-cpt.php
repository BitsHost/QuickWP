<?php
/**
 * QuickWP v2 - Custom Post Type Controller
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
    $cptSlug = trim($_POST['cpt_slug'] ?? $config->getDefaultCptSlug());
    $customEndpoint = trim($_POST['cpt_endpoint'] ?? '');
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $excerpt = trim($_POST['excerpt'] ?? '');
    $status = $_POST['status'] ?? 'draft';
    $slug = trim($_POST['slug'] ?? '');
    $categories = trim($_POST['categories'] ?? '');
    $tags = trim($_POST['tags'] ?? '');

    if ($cptSlug === '') {
        $error = 'CPT slug is required.';
    } elseif ($title === '' || $content === '') {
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

        $result = $qwp->cpt()->create(
            $cptSlug,
            $data,
            $customEndpoint !== '' ? $customEndpoint : null
        );

        if (QuickWP::isSuccess($result)) {
            $itemId = QuickWP::getId($result);
            $itemLink = QuickWP::getLink($result);
            $safeLabel = htmlspecialchars(ucfirst($cptSlug), ENT_QUOTES, 'UTF-8');

            if ($itemLink) {
                $message = $safeLabel . ' created: <a href="' . htmlspecialchars($itemLink, ENT_QUOTES, 'UTF-8') . '" target="_blank">View</a>';
            } elseif ($itemId) {
                $message = $safeLabel . ' created. ID: ' . $itemId;
            } else {
                $message = $safeLabel . ' created successfully.';
            }
        } else {
            $error = 'Error: ' . QuickWP::getError($result);
        }
    }
    }
}

$pageTitle = 'Custom Post Type';
$heading = 'Create Custom Post Type Item';
$activeNav = 'cpt';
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

        <div class="cpt-section" style="margin-top: 0; padding-top: 0; border-top: none;">
            <div class="row">
                <div>
                    <label for="cpt_slug">CPT Slug *</label>
                    <input type="text" id="cpt_slug" name="cpt_slug" required 
                           placeholder="e.g. product, portfolio, event"
                           value="<?= htmlspecialchars($_POST['cpt_slug'] ?? $config->getDefaultCptSlug()) ?>">
                    <p class="hint">The REST API slug for the custom post type</p>
                </div>
                <div>
                    <label for="cpt_endpoint">Custom Endpoint (optional)</label>
                    <input type="text" id="cpt_endpoint" name="cpt_endpoint" 
                           placeholder="Full URL if different from derived"
                           value="<?= htmlspecialchars($_POST['cpt_endpoint'] ?? '') ?>">
                    <p class="hint">Override the auto-derived endpoint</p>
                </div>
            </div>
        </div>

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
                <p class="hint">If CPT supports categories</p>
            </div>
            <div>
                <label for="tags">Tags</label>
                <div id="tags-picker" class="picker-container">
                    <small class="picker-empty">Loading tags...</small>
                </div>
                <input type="text" id="tags" name="tags" placeholder="e.g. 3, 7" value="<?= htmlspecialchars($_POST['tags'] ?? '') ?>">
                <p class="hint">If CPT supports tags</p>
            </div>
        </div>

        <button type="submit">Create CPT Item</button>
    </form>
</div>

<script>
TaxonomyPicker.init({
    categoriesEndpoint: <?= json_encode($config->getCategoriesEndpoint()) ?>,
    tagsEndpoint: <?= json_encode($config->getTagsEndpoint()) ?>
});
</script>
</body>
</html>
