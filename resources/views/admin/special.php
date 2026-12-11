<?php if ($page === 'password'): ?>
    <?= partial('admin/heading',  ['title' => 'Change Password', 'description' => 'Set a new password for your admin account.']) ?>
    <form method="post" class="admin-panel admin-form admin-password">
        <?= csrfField() ?>
        <label>New password<input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="1024" aria-describedby="admin-password-help" required></label>
        <p id="admin-password-help" class="admin-muted">Use at least 12 characters. Saving signs you out of all admin sessions.</p>
        <div class="admin-actions"><button class="admin-primary">Change password</button></div>
    </form>
<?php elseif ($page === 'notifications'): ?>
    <?= partial('admin/heading',  ['title' => 'Notification Settings', 'description' => 'Manage which messages appear while you work in the admin panel.']) ?>
    <section class="admin-panel admin-preferences"><h2>In-app notifications</h2>
        <label class="admin-check"><input type="checkbox" id="success-notices" checked>Show success messages</label>
        <p>Applies to this browser. Error messages are always shown.</p>
    </section>
    <form method="post" class="admin-panel admin-form">
        <?= csrfField() ?>
        <h2>Record a verified purchase</h2>
        <label>Book<select name="book_id" required><?php foreach ($books as $book): ?><option value="<?= e($book->id) ?>"><?= e($book->title) ?></option><?php endforeach; ?></select></label>
        <label>Public display name<input name="display_name" maxlength="80" required></label>
        <label>Purchase reference<input name="reference" maxlength="255" required></label>
        <label class="admin-check"><input type="checkbox" name="confirmed" value="1" required>I verified this purchase and have permission to display the name.</label>
        <div class="admin-actions"><button class="admin-primary">Save verified purchase</button></div>
    </form>
<?php elseif ($page === 'email-settings'): ?>
    <?= partial('admin/heading', ['title' => 'Email Settings', 'description' => 'Configure the SMTP server that sends purchased ebooks.']) ?>
    <form method="post" class="admin-panel admin-form">
        <?= csrfField() ?>
        <label>SMTP server URL<input name="url" value="<?= e(old('url', $mail['url'] ?? '')) ?>" placeholder="smtps://smtp.example.com:465" maxlength="512" required></label>
        <p class="admin-muted">Use smtps:// for TLS on connect or smtp:// for STARTTLS.</p>
        <label>SMTP username<input name="username" value="<?= e(old('username', $mail['username'] ?? '')) ?>" maxlength="254"></label>
        <label>SMTP password<input type="password" name="smtp_password" maxlength="1024" autocomplete="new-password"></label>
        <p class="admin-muted">Leave the password blank to keep the saved password. Clear the username to disable SMTP authentication.</p>
        <label>Sender email<input type="email" name="from" value="<?= e(old('from', $mail['from'] ?? '')) ?>" maxlength="254" required></label>
        <label>Test recipient<input type="email" name="test_recipient" value="<?= e(old('test_recipient', $mail['test_recipient'] ?? '')) ?>" maxlength="254"></label>
        <p class="admin-muted">Test orders send only to this address. Leave it blank to pause test delivery.</p>
        <h2>Purchase email</h2>
        <label>Subject<input name="subject" maxlength="160" value="<?= e(old('subject', ($mail['subject'] ?? '') ?: DEFAULT_PURCHASE_SUBJECT)) ?>"></label>
        <label>Message<textarea name="body" rows="6" maxlength="5000"><?= e(old('body', ($mail['body'] ?? '') ?: DEFAULT_PURCHASE_BODY)) ?></textarea></label>
        <p class="admin-muted">The order reference and purchased PDFs are added automatically. Blank fields use the default text.</p>
        <div class="admin-actions"><button class="admin-primary">Save email settings</button></div>
    </form>
<?php else: ?>
    <?= partial('admin/heading',  ['title' => 'Footer', 'description' => 'Edit the text and links shown below the featured author.']) ?>
    <form method="post" class="admin-panel admin-form admin-footer-form">
        <?= csrfField() ?> <?= methodField('PUT') ?>
        <fieldset class="admin-form admin-footer-fields">
            <?php foreach (['eyebrow'=>'Section label','heading'=>'Heading','description'=>'Description','quote'=>'Quote','copyright'=>'Copyright line'] as $name=>$label): ?>
                <label><?= e($label) ?>
                <?php if (in_array($name,['description','quote'])): ?><textarea name="<?= e($name) ?>" rows="3" maxlength="10000"><?= e(old($name, $footer->$name ?? '')) ?></textarea>
                <?php else: ?><input name="<?= e($name) ?>" value="<?= e(old($name, $footer->$name ?? '')) ?>" <?= ($name === 'heading') ? 'required' : '' ?>><?php endif; ?>
                </label>
            <?php endforeach; ?>
            <div class="admin-footer-links-header"><h2>Footer links</h2><button type="button" class="admin-secondary" data-add-link><?= partial('components/icon', ['name' => 'plus', 'size' => '14']) ?> Add link</button></div>
            <p class="admin-muted">Use an HTTP(S) address, a site path, or a section link like #books.</p>
            <div id="footer-links">
                <?php foreach (old('links', $footer->links ?? []) as $index => $link): ?>
                <div class="admin-footer-link"><label>Label<input name="links[<?= e($index) ?>][label]" value="<?= e($link['label']) ?>"></label><label>URL<input name="links[<?= e($index) ?>][url]" value="<?= e($link['url']) ?>"></label><button type="button" class="admin-secondary" data-remove-link>Remove</button></div>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <div class="admin-actions"><button class="admin-primary">Save footer</button></div>
    </form>
<?php endif; ?>
