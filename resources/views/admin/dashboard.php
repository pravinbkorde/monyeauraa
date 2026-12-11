<div class="admin-dashboard">
    <div class="admin-page-heading"><div><h1>Dashboard</h1><p>Track your collection and manage your moneyauraa.com EBOOKS storefront.</p></div><a class="admin-primary" href="/admin/books">Manage books <?= partial('components/icon', ['name' => 'arrow-right']) ?></a></div>
    <dl class="admin-cards" aria-label="Catalog totals">
        <?php foreach ($counts as [$label, $total, $icon, $tone]): ?>
        <div class="admin-panel admin-stat"><dt><span class="admin-nav-icon <?= e($tone) ?>"><?= partial('components/icon', ['name' => $icon, 'size' => '16']) ?></span><?= e($label) ?></dt><dd><?= e(number_format($total)) ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <section class="admin-panel">
        <div class="admin-dashboard-panel-heading">
            <h2>Sales analytics · <?= e(ucfirst($salesMode)) ?></h2>
            <div><a href="/admin?mode=<?= $salesMode === 'live' ? 'test' : 'live' ?>">View <?= $salesMode === 'live' ? 'test' : 'live' ?> sales</a>
                · <a href="/admin/payments?mode=<?= e($salesMode) ?>">Payments</a></div>
        </div>
        <dl class="admin-cards" aria-label="Sales totals">
            <?php foreach (['Orders' => $sales->orders, 'Paid orders' => $sales->paid,
                'Gross sales' => salesAmount($sales->gross), 'Refunds' => salesAmount($sales->refunds),
                'Sales after refunds' => salesAmount((int) $sales->gross - (int) $sales->refunds),
                'Failed orders' => $sales->failed, 'Email pending' => $sales->delivery_pending,
                'Email needs review' => $sales->delivery_attention] as $metric => $value): ?>
                <div class="admin-stat"><dt><?= e($metric) ?></dt><dd><?= e($value) ?></dd></div>
            <?php endforeach; ?>
        </dl>
        <h3>Top-selling ebooks</h3>
        <?php if ($topBooks): ?>
            <ul><?php foreach ($topBooks as $sellingBook): ?>
                <li><?= e($sellingBook->title) ?> · <?= e($sellingBook->units) ?></li>
            <?php endforeach; ?></ul>
        <?php else: ?><p class="admin-muted">No sales recorded for this mode.</p><?php endif; ?>
    </section>
    <div class="admin-dashboard-grid">
        <section class="admin-panel admin-dashboard-recent">
            <div class="admin-dashboard-panel-heading"><h2>Recently added books</h2><a href="/admin/books">View all <?= partial('components/icon', ['name' => 'arrow-right', 'size' => '13']) ?></a></div>
            <?php if ($books === []): ?><p class="admin-muted">No books have been added yet.</p>
            <?php else: ?><ul class="admin-recent">
                <?php foreach ($books as $book): ?>
                <li><div class="admin-record-name">
                    <?php if ($book->cover_image): ?><img src="/admin/media/images/<?= e(rawurlencode($book->cover_image)) ?>" alt="">
                    <?php else: ?><span class="admin-cover-fallback"><?= partial('components/icon', ['name' => 'book-open', 'size' => '14']) ?></span><?php endif; ?>
                    <div><strong><?= e($book->title) ?></strong><small><?= e($book->category->name) ?></small></div>
                </div><span class="<?= e(cssClasses(['admin-status','active' => $book->active])) ?>"><?= e($book->active ? 'Active' : 'Inactive') ?></span><time data-admin-date="<?= e($book->created_at?->format(DATE_ATOM)) ?>" datetime="<?= e($book->created_at?->format(DATE_ATOM)) ?>"><?= e($book->created_at?->format('M j, Y')) ?></time></li>
                <?php endforeach; ?>
            </ul><?php endif; ?>
        </section>
        <div class="admin-dashboard-side">
            <section class="admin-panel"><h2>Publication status</h2>
                <?php if ($bookTotal): ?>
                <p class="admin-share"><strong><?= e($activeShare) ?>%</strong> <span>of books marked active</span></p>
                <div class="admin-share-bar" aria-hidden="true"><span style="width:<?= e($activeShare) ?>%"></span></div>
                <div class="admin-share-labels"><span><?= e($activeBooks) ?> active</span><span><?= e($bookTotal - $activeBooks) ?> inactive</span></div>
                <?php else: ?><p class="admin-muted">Add a book to see its publication status here.</p><?php endif; ?>
            </section>
            <section class="admin-panel"><h2>Quick links</h2><ul class="admin-shortcuts">
                <?php foreach ([['/admin/landing-page','Landing Page','layout-template','purple'],['/admin/categories','Categories','tags','teal'],['/admin/authors','Authors','user-round','blue'],['/admin/footer','Footer','file-text','amber']] as [$url,$label,$icon,$tone]): ?>
                <li><a href="<?= e($url) ?>"><span class="admin-nav-icon <?= e($tone) ?>"><?= partial('components/icon', ['name' => $icon, 'size' => '14']) ?></span><?= e($label) ?><?= partial('components/icon', ['name' => 'arrow-right', 'size' => '14']) ?></a></li>
                <?php endforeach; ?>
            </ul></section>
        </div>
    </div>
</div>
