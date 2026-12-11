<main class="admin-login">
    <div class="admin-login-backdrop" aria-hidden="true"><span class="admin-login-glow"></span><span class="admin-login-glow"></span><span class="admin-login-rings"></span></div>
    <form method="post" action="/admin/login" class="admin-panel">
        <?= csrfField() ?>
        <a href="/" class="admin-brand" aria-label="moneyauraa.com EBOOKS Admin Panel"><?= partial('components/brand', ['subtitle' => 'Admin Panel']) ?></a>
        <?= partial('admin/heading',  ['title' => 'Admin sign in', 'description' => 'Sign in to manage your storefront.']) ?>
        <label>Username<input name="username" value="<?= e(old('username')) ?>" autocomplete="username" required></label>
        <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
        <?php if ($error !== ''): ?><p role="alert" class="admin-error"><?= e($error) ?></p><?php endif; ?>
        <button class="admin-primary">Sign in</button>
    </form>
</main>
