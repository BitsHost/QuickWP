<?php
/**
 * QuickWP - Menu Manager Controller (WordPress 5.9+ REST Menus API)
 */

require_once __DIR__ . '/partials/bootstrap.php';

use QuickWP\QuickWP;
use QuickWP\Http\CsrfProtection;

$message = null;
$error = null;
$selectedMenuId = (int) ($_POST['menu_id'] ?? $_GET['menu_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!CsrfProtection::validate()) {
        $error = $t->get('common.csrf_error');
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'create_menu') {
            $name = trim($_POST['menu_name'] ?? '');
            $slug = trim($_POST['menu_slug'] ?? '');
            if ($name === '') {
                $error = 'Menu name is required.';
            } else {
                $res = $qwp->menus()->createNavMenu($name, $slug);
                if (QuickWP::isSuccess($res)) {
                    $selectedMenuId = (int) (QuickWP::getId($res) ?? 0);
                    $message = 'Menu created successfully. ID: ' . $selectedMenuId;
                } else {
                    $error = 'Error creating menu: ' . QuickWP::getError($res);
                }
            }
        } elseif ($action === 'add_item' && $selectedMenuId > 0) {
            $title = trim($_POST['item_title'] ?? '');
            $url = trim($_POST['item_url'] ?? '');
            $order = (int) ($_POST['menu_order'] ?? 0);
            $target = trim($_POST['target'] ?? '');

            if ($title === '' || $url === '') {
                $error = 'Item title and URL are required.';
            } else {
                $itemData = ['title' => $title, 'url' => $url];
                if ($order > 0) {
                    $itemData['menu_order'] = $order;
                }
                if ($target !== '') {
                    $itemData['target'] = $target;
                }

                $res = $qwp->menus()->createMenuItem($selectedMenuId, $itemData);
                if (QuickWP::isSuccess($res)) {
                    $message = 'Menu item added. ID: ' . (QuickWP::getId($res) ?? '');
                } else {
                    $error = 'Error adding menu item: ' . QuickWP::getError($res);
                }
            }
        } elseif ($action === 'delete_item') {
            $itemId = (int) ($_POST['item_id'] ?? 0);
            if ($itemId > 0) {
                $res = $qwp->menus()->deleteMenuItem($itemId, true);
                if (QuickWP::isSuccess($res)) {
                    $message = 'Menu item #' . $itemId . ' deleted.';
                } else {
                    $error = 'Error deleting item: ' . QuickWP::getError($res);
                }
            }
        }
    }
}

$menus = [];
$menusResult = $qwp->menus()->getNavMenus();
if (QuickWP::isSuccess($menusResult) && is_array($menusResult['json'])) {
    $menus = $menusResult['json'];
    if ($selectedMenuId === 0 && !empty($menus[0]['id'])) {
        $selectedMenuId = (int) $menus[0]['id'];
    }
} elseif (!$error) {
    $error = 'Could not load menus (requires WordPress 5.9+ and authenticated admin user): ' . QuickWP::getError($menusResult);
}

$menuItems = [];
if ($selectedMenuId > 0) {
    $itemsResult = $qwp->menus()->getMenuItems($selectedMenuId);
    if (QuickWP::isSuccess($itemsResult) && is_array($itemsResult['json'])) {
        $menuItems = $itemsResult['json'];
    }
}

$pageTitle = $t->get('nav.menus');
$heading = $t->get('menus.heading');
$activeNav = 'menus';
$containerClass = 'wide';
require __DIR__ . '/partials/header.php';
?>

    <?php if ($message): ?>
        <div class="message success"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="message error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="grid-2">
        <div class="form-card">
            <h2><?= $t->e('menus.select_menu') ?></h2>
            <?php if (!empty($menus)): ?>
                <form method="get">
                    <?php if ($siteKey !== ''): ?>
                        <input type="hidden" name="site" value="<?= htmlspecialchars($siteKey, ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <label for="menu_id"><?= $t->e('menus.nav_menu') ?></label>
                    <select id="menu_id" name="menu_id" onchange="this.form.submit()">
                        <?php foreach ($menus as $menu): ?>
                            <option value="<?= (int) $menu['id'] ?>" <?= ((int) $menu['id'] === $selectedMenuId) ? 'selected' : '' ?>>
                                <?= htmlspecialchars((string) ($menu['name'] ?? '#' . $menu['id']), ENT_QUOTES, 'UTF-8') ?> (ID: <?= (int) $menu['id'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            <?php else: ?>
                <p class="hint"><?= $t->e('menus.no_menus') ?></p>
            <?php endif; ?>
        </div>

        <div class="form-card">
            <h2><?= $t->e('menus.create_menu') ?></h2>
            <form method="post">
                <?= CsrfProtection::field() ?>
                <input type="hidden" name="action" value="create_menu">
                <?php if ($siteKey !== ''): ?>
                    <input type="hidden" name="site" value="<?= htmlspecialchars($siteKey, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <label for="menu_name"><?= $t->e('menus.menu_name') ?></label>
                <input type="text" id="menu_name" name="menu_name" required placeholder="e.g. Main Navigation">
                <label for="menu_slug"><?= $t->e('menus.slug_optional') ?></label>
                <input type="text" id="menu_slug" name="menu_slug" placeholder="main-navigation">
                <button type="submit"><?= $t->e('menus.create_btn') ?></button>
            </form>
        </div>
    </div>

    <?php if ($selectedMenuId > 0): ?>
        <div class="form-card" style="margin-top: 20px;">
            <h2><?= $t->e('menus.add_item') ?> (#<?= $selectedMenuId ?>)</h2>
            <form method="post">
                <?= CsrfProtection::field() ?>
                <input type="hidden" name="action" value="add_item">
                <input type="hidden" name="menu_id" value="<?= $selectedMenuId ?>">
                <?php if ($siteKey !== ''): ?>
                    <input type="hidden" name="site" value="<?= htmlspecialchars($siteKey, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <div class="row">
                    <div>
                        <label for="item_title"><?= $t->e('common.title') ?> *</label>
                        <input type="text" id="item_title" name="item_title" required placeholder="e.g. Documentation">
                    </div>
                    <div>
                        <label for="item_url">URL *</label>
                        <input type="url" id="item_url" name="item_url" required placeholder="https://example.com/docs">
                    </div>
                </div>
                <div class="row">
                    <div>
                        <label for="menu_order"><?= $t->e('menus.order') ?></label>
                        <input type="number" id="menu_order" name="menu_order" value="0" min="0">
                    </div>
                    <div>
                        <label for="target"><?= $t->e('menus.target') ?></label>
                        <select id="target" name="target">
                            <option value=""><?= $t->e('menus.same_tab') ?></option>
                            <option value="_blank"><?= $t->e('menus.new_tab') ?></option>
                        </select>
                    </div>
                </div>
                <button type="submit"><?= $t->e('menus.add_item_btn') ?></button>
            </form>
        </div>

        <div style="margin-top: 20px;">
            <h2><?= $t->e('menus.items_heading') ?> (<?= count($menuItems) ?>)</h2>
            <?php if (empty($menuItems)): ?>
                <p class="hint"><?= $t->e('menus.no_items') ?></p>
            <?php else: ?>
                <table style="width: 100%; border-collapse: collapse; margin-top: 8px;">
                    <thead>
                        <tr style="border-bottom: 2px solid var(--border); text-align: left;">
                            <th style="padding: 8px;">ID</th>
                            <th style="padding: 8px;"><?= $t->e('common.title') ?></th>
                            <th style="padding: 8px;">URL</th>
                            <th style="padding: 8px;"><?= $t->e('menus.order') ?></th>
                            <th style="padding: 8px;"><?= $t->e('menus.action') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($menuItems as $item): ?>
                            <?php $itemTitle = is_array($item['title'] ?? null) ? ($item['title']['rendered'] ?? '') : ($item['title'] ?? ''); ?>
                            <tr style="border-bottom: 1px solid var(--border);">
                                <td style="padding: 8px;"><?= (int) ($item['id'] ?? 0) ?></td>
                                <td style="padding: 8px;"><?= htmlspecialchars((string) $itemTitle, ENT_QUOTES, 'UTF-8') ?></td>
                                <td style="padding: 8px;"><a href="<?= htmlspecialchars((string) ($item['url'] ?? '#'), ENT_QUOTES, 'UTF-8') ?>" target="_blank"><?= htmlspecialchars((string) ($item['url'] ?? ''), ENT_QUOTES, 'UTF-8') ?></a></td>
                                <td style="padding: 8px;"><?= (int) ($item['menu_order'] ?? 0) ?></td>
                                <td style="padding: 8px;">
                                    <form method="post" style="display: inline;" onsubmit="return confirm('Delete this menu item?');">
                                        <?= CsrfProtection::field() ?>
                                        <input type="hidden" name="action" value="delete_item">
                                        <input type="hidden" name="menu_id" value="<?= $selectedMenuId ?>">
                                        <input type="hidden" name="item_id" value="<?= (int) ($item['id'] ?? 0) ?>">
                                        <?php if ($siteKey !== ''): ?>
                                            <input type="hidden" name="site" value="<?= htmlspecialchars($siteKey, ENT_QUOTES, 'UTF-8') ?>">
                                        <?php endif; ?>
                                        <button type="submit" style="margin: 0; padding: 4px 10px; background: var(--error); font-size: 0.8rem;"><?= $t->e('common.delete') ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    <?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
