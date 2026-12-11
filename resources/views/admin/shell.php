<?php
    $groups = [
        'Overview' => [['/admin', 'Dashboard', 'layout-dashboard', 'blue'], ['/admin/payments', 'Payments', 'file-text', 'teal']],
        'Website Management' => [['/admin/landing-page', 'Landing Page', 'layout-template', 'purple'], ['/admin/footer', 'Footer', 'layout-template', 'teal']],
        'Collection Management' => [['/admin/books', 'All Books', 'library', 'blue'], ['/admin/categories', 'Categories', 'tags', 'teal'], ['/admin/authors', 'Authors', 'user-round', 'purple']],
        'Settings' => [['/admin/notifications', 'Notification Settings', 'bell', 'amber'], ['/admin/email-settings', 'Email Settings', 'file-text', 'teal'], ['/admin/password', 'Change Password', 'key-round', 'purple']],
    ];
    $selected = null;
    foreach (array_merge(...array_values($groups)) as $item) {
        if ($item[0] === requestPath() || ($item[0] !== '/admin' && str_starts_with(requestPath(), $item[0].'/'))) {
            $selected = $item;
            break;
        }
    }
?>
<div class="admin-shell">
    <div class="admin-sidebar-slot"><aside id="admin-sidebar" class="admin-sidebar">
        <a href="/admin" class="admin-brand" aria-label="moneyauraa.com EBOOKS Admin Panel"><?= partial('components/brand', ['subtitle' => 'Admin Panel']) ?></a>
        <nav aria-label="Admin navigation">
            <?php foreach ($groups as $group => $items): ?>
            <details class="admin-nav-group" open><summary><?= e($group) ?><?= partial('components/icon', ['name' => 'chevron-down', 'size' => '13']) ?></summary><div>
                <?php foreach ($items as [$url, $label, $icon, $tone]): ?>
                <a href="<?= e($url) ?>" title="<?= e($label) ?>" class="<?= e(cssClasses(['admin-nav-item', 'active' => ($selected[0] ?? '') === $url])) ?>">
                    <span class="admin-nav-icon <?= e($tone) ?>"><?= partial('components/icon', ['name' => $icon]) ?></span><span class="admin-nav-label"><?= e($label) ?></span>
                </a>
                <?php endforeach; ?>
            </div></details>
            <?php endforeach; ?>
            <details class="admin-nav-group admin-account" open><summary>Account<?= partial('components/icon', ['name' => 'chevron-down', 'size' => '13']) ?></summary><div>
                <form method="post" action="/admin/logout"><?= csrfField() ?><button class="admin-nav-item" title="Logout"><span class="admin-nav-icon rose"><?= partial('components/icon', ['name' => 'log-out']) ?></span><span class="admin-nav-label">Logout</span></button></form>
            </div></details>
        </nav>
    </aside></div>
    <button class="admin-scrim d-none" aria-label="Close navigation"></button>
    <div class="admin-content">
        <header class="admin-topbar">
            <button class="admin-icon-button" data-menu-toggle aria-label="Toggle sidebar" aria-controls="admin-sidebar" aria-expanded="true"><?= partial('components/icon', ['name' => 'panel-left', 'size' => '17']) ?></button>
            <nav class="admin-crumb" aria-label="Breadcrumb"><a href="/admin">Admin</a><?= partial('components/icon', ['name' => 'chevron-right', 'size' => '13']) ?><span aria-current="page"><?= e($selected[1] ?? '') ?></span></nav>
            <button type="button" class="admin-icon-button admin-profile" aria-label="Admin profile" popovertarget="admin-profile"><?= partial('components/icon', ['name' => 'user-round', 'size' => '17']) ?></button>
                <div class="admin-popover" id="admin-profile" popover="auto" aria-label="Admin profile"><p><?= e($admin->username) ?></p><a href="/"><?= partial('components/icon', ['name' => 'external-link']) ?>View website</a>
                <form method="post" action="/admin/logout"><?= csrfField() ?><button><?= partial('components/icon', ['name' => 'log-out']) ?>Logout</button></form></div>

        </header>
        <main class="admin-main"><?= $body ?></main>
    </div>
</div>
<?php if ($message): ?><div class="admin-toast success" role="status"><?= e($message) ?> <button aria-label="Dismiss message">×</button></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="admin-toast error" role="alert"><?= e($error) ?> <button aria-label="Dismiss message">×</button></div><?php endif; ?>
