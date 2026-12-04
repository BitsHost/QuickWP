<?php
/**
 * QuickWP v2 - Upload Media Controller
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
    $altText = trim($_POST['alt_text'] ?? '');
    $caption = trim($_POST['caption'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $attachPost = (int)($_POST['attach_post_id'] ?? 0);
    $featuredFor = (int)($_POST['featured_for_post_id'] ?? 0);

    if (empty($_FILES['media_file']['name'])) {
        $error = 'Please select a file to upload.';
    } else {
        $data = [];
        if ($title !== '') $data['title'] = $title;
        if ($altText !== '') $data['alt_text'] = $altText;
        if ($caption !== '') $data['caption'] = $caption;
        if ($description !== '') $data['description'] = $description;
        if ($attachPost > 0) $data['post'] = $attachPost;

        $result = $qwp->media()->upload(
            $_FILES['media_file'],
            $data
        );

        if (QuickWP::isSuccess($result)) {
            $mediaId = QuickWP::getId($result);
            $mediaUrl = $result['json']['source_url'] ?? ($result['json']['guid']['rendered'] ?? null);

            $messageParts = [];
            if ($mediaUrl) {
                $messageParts[] = 'Media uploaded: <a href="' . htmlspecialchars($mediaUrl, ENT_QUOTES, 'UTF-8') . '" target="_blank">View File</a>';
            }
            if ($mediaId) {
                $messageParts[] = 'ID: ' . $mediaId;
            }

            // Set as featured image
            if ($featuredFor > 0 && $mediaId) {
                $featuredResult = $qwp->media()->setFeaturedImage(
                    $featuredFor,
                    $mediaId
                );

                if (QuickWP::isSuccess($featuredResult)) {
                    $messageParts[] = 'Featured image set for Post ID ' . $featuredFor;
                } else {
                    $messageParts[] = 'Could not set featured image: ' . QuickWP::getError($featuredResult);
                }
            }

            $message = implode(' | ', $messageParts);
        } else {
            $error = 'Error: ' . QuickWP::getError($result);
        }
    }
    }
}

$pageTitle = 'Upload Media';
$heading = 'Upload Media';
$activeNav = 'media';
$extraHead = '<style>textarea { min-height: 80px; }</style>';
require __DIR__ . '/partials/header.php';
?>

    <?php if ($message): ?>
        <div class="message success"><?= $message ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <?= CsrfProtection::field() ?>
        <?php if ($siteKey !== ''): ?>
            <input type="hidden" name="site" value="<?= htmlspecialchars($siteKey) ?>">
        <?php endif; ?>

        <div class="file-upload">
            <label for="media_file">Select File *</label>
            <input type="file" id="media_file" name="media_file" required>
        </div>

        <div class="row">
            <div>
                <label for="title">Title</label>
                <input type="text" id="title" name="title" value="<?= htmlspecialchars($_POST['title'] ?? '') ?>">
            </div>
            <div>
                <label for="alt_text">Alt Text</label>
                <input type="text" id="alt_text" name="alt_text" value="<?= htmlspecialchars($_POST['alt_text'] ?? '') ?>">
            </div>
        </div>

        <label for="caption">Caption</label>
        <textarea id="caption" name="caption"><?= htmlspecialchars($_POST['caption'] ?? '') ?></textarea>

        <label for="description">Description</label>
        <textarea id="description" name="description"><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>

        <div class="row">
            <div>
                <label for="attach_post_id">Attach to Post ID</label>
                <input type="number" id="attach_post_id" name="attach_post_id" min="0" value="<?= htmlspecialchars($_POST['attach_post_id'] ?? '0') ?>">
                <p class="hint">0 = no attachment</p>
            </div>
            <div>
                <label for="featured_for_post_id">Set as Featured Image for Post ID</label>
                <input type="number" id="featured_for_post_id" name="featured_for_post_id" min="0" value="<?= htmlspecialchars($_POST['featured_for_post_id'] ?? '0') ?>">
                <p class="hint">0 = don't set as featured</p>
            </div>
        </div>

        <button type="submit">Upload Media</button>
    </form>
</div>
</body>
</html>
