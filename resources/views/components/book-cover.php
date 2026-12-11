<?php
$image ??= null;
$color ??= '#253e37';
$ink ??= '#e8d4a2';
?>
<span class="cover" style="--c:<?= e($color) ?>;--ink:<?= e($ink) ?>" aria-hidden="true">
    <?php if ($image): ?>
        <img class="uploaded-cover" src="/media/images/<?= e(rawurlencode($image)) ?>" alt="">
    <?php else: ?>
        <small>moneyauraa.com EBOOKS</small><strong><?= e($title) ?></strong>
        <svg viewBox="0 0 100 85" fill="none" stroke="currentColor" stroke-width=".7">
            <?php for ($index = 0; $index < 9; $index++): ?>
                <ellipse cx="50" cy="42" rx="<?= e(13 + $index * 1.6) ?>" ry="38" transform="rotate(<?= e($index * 20) ?> 50 42)"/>
            <?php endfor; ?>
            <circle cx="50" cy="42" r="7"/>
        </svg>
        <small>INDEPENDENT WRITING</small>
    <?php endif; ?>
</span>
