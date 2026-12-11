<footer class="site-footer">
    <section class="author author-note" aria-labelledby="behind-the-pages"><div class="wrap" data-quote="<?= e($footer->quote ? 'true' : 'false') ?>">
        <div class="footer-copy">
            <?php if ($footer->eyebrow): ?><div class="eyebrow"><?= e($footer->eyebrow) ?></div><?php endif; ?>
            <h2 id="behind-the-pages"><?= e($footer->heading) ?></h2>
            <?php if ($footer->description): ?><p><?= e($footer->description) ?></p><?php endif; ?>
            <?php if ($footer->links): ?><nav class="footer-links" aria-label="Footer links">
                <?php foreach ($footer->links as $link): ?><a href="<?= e($link['url']) ?>" class="outline author-link"><?= e($link['label']) ?></a><?php endforeach; ?>
            </nav><?php endif; ?>
        </div>
        <?php if ($footer->quote): ?><div class="quote"><?= e($footer->quote) ?></div><?php endif; ?>
    </div></section>
    <?php if ($footer->copyright): ?><div class="wrap footer-copyright"><?= e($footer->copyright) ?></div><?php endif; ?>
</footer>
