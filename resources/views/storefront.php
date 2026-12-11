<?php
    $palettes = [
        ['#253e37', '#e8d4a2', '#e6ddc8'], ['#aa684f', '#fff0d7', '#f0dcd0'],
        ['#d3bd8c', '#463d2a', '#eae5d7'], ['#293851', '#d7dcef', '#d9e0e6'],
        ['#73566e', '#f2dce4', '#e9dce5'], ['#687451', '#f0e4bc', '#e1e3d4'],
    ];
?>
<header>
    <nav class="wrap" aria-label="Main navigation">
        <a class="brand" href="#home"><?= partial('components/brand', []) ?></a>
        <div class="links"><a href="#books">Books</a><a href="#author">The author</a></div>
    </nav>
    <div class="purchase-notice-region" role="status" aria-atomic="true"></div>
</header>
<main id="home">
    <?php if ($landing): ?>
    <section class="hero wrap">
        <div class="hero-copy">
            <div class="eyebrow">Independent stories · Edition 01</div>
            <h1><?= e($landing->heading) ?><br><em><?= e($landing->subheading) ?></em></h1>
            <p><?= e($landing->description) ?></p>
            <a class="primary" href="<?= e($landing->button_link) ?>"><?= e($landing->button_text) ?></a>
        </div>
        <div class="stage" aria-label="Featured edition, <?= e($landing->book_title) ?>" role="img">
            <div class="orbit"></div><div class="orbit two"></div>
            <div class="float"><?= partial('components/book-cover', ['title' => $landing->book_title, 'image' => $landing->book_image]) ?></div>
            <div class="stage-note"><span>FEATURED EDITION</span><?php if ($books): ?><span>01 / <?= e(str_pad(count($books), 2, '0', STR_PAD_LEFT)) ?></span><?php endif; ?></div>
        </div>
    </section>
    <?php endif; ?>
    <div class="strip" aria-hidden="true"><div class="ticker">
        <?php for ($copy = 0; $copy < 2; $copy++): ?>
        <span>✦ &nbsp; Stories to keep &nbsp; · &nbsp; Read a little deeper &nbsp; · &nbsp; Independent writing &nbsp; · &nbsp; Made for curious minds &nbsp; ·</span>
        <?php endfor; ?>
    </div></div>
    <section class="section wrap" id="books">
        <div class="heading"><div><div class="eyebrow">The collection</div><h2>Find your chapter.</h2></div><span class="muted">Digital editions · INR</span></div>
        <div class="tools">
            <button class="active" data-category="" aria-pressed="true">All books</button>
            <?php foreach ($categories as $category): ?>
                <button data-category="<?= e($category->id) ?>" aria-pressed="false"><?= e($category->name) ?></button>
            <?php endforeach; ?>
            <input type="search" aria-label="Search books" placeholder="Search books…">
        </div>
        <div class="grid">
            <?php foreach ($books as $book): ?>
                <?php [$color, $ink, $background] = $palettes[($book->id - 1) % count($palettes)]; ?>
                <article class="card" data-book="<?= e($book->id) ?>" data-category-id="<?= e($book->category_id) ?>">
                    <button class="art" style="--bg:<?= e($background) ?>" aria-label="View <?= e($book->title) ?>" data-action="details" data-id="<?= e($book->id) ?>">
                        <?= partial('components/book-cover', ['title' => $book->title, 'image' => $book->cover_image, 'color' => $color, 'ink' => $ink]) ?>
                    </button>
                    <h3><?= e($book->title) ?></h3><div class="muted"><?= e($book->category->name) ?> · eBook</div>
                    <div class="card-bottom"><span class="price" data-price="<?= e($book->price_cents / 100) ?>">₹<?= e(rtrim(rtrim(number_format($book->price_cents / 100, 2, '.', ''), '0'), '.')) ?></span><button class="buy-now" data-action="checkout" data-id="<?= e($book->id) ?>">Buy now</button></div>
                </article>
            <?php endforeach; ?>
            <p role="status" id="no-books" <?php if ($books): ?> hidden <?php endif; ?>>No books match your search.</p>
        </div>
    </section>
    <div id="author">
        <?php if ($author): ?>
        <section class="author" aria-labelledby="author-heading"><div class="wrap">
            <div class="author-copy"><div class="eyebrow">Meet the author</div><h2 id="author-heading"><?= e($author->name) ?></h2>
                <?php if ($author->bio): ?><p><?= e($author->bio) ?></p><?php endif; ?>
                <a href="#books" class="outline author-link">Explore the books</a>
            </div>
            <div class="author-portrait">
                <?php if ($author->photo): ?><img src="/media/images/<?= e(rawurlencode($author->photo)) ?>" alt="">
                <?php else: ?><span aria-hidden="true"><?= e(initials($author->name)) ?></span><?php endif; ?>
            </div>
        </div></section>
        <?php endif; ?>
    </div>
</main>
<?= partial('components/store-footer', ['footer' => $footer]) ?>
<dialog aria-labelledby="store-dialog-title"><button class="close" aria-label="Close" data-action="close">×</button><h2 id="store-dialog-title" tabindex="-1"></h2><div id="store-dialog-body"></div></dialog>
<?php $storeData = ['books' => array_map(fn ($book) => [
    'id' => $book->id, 'title' => $book->title, 'category' => $book->category->name,
    'price' => $book->price_cents / 100, 'description' => $book->description,
    'orderable' => empty($checkout['mode']) || ($book->price_cents >= 100 && purchasePdf($book->pdf_file) !== null)], $books),
    'notices' => $notices, 'checkout' => $checkout]; ?>
<script type="application/json" id="store-data"><?= htmlJson($storeData) ?></script>
