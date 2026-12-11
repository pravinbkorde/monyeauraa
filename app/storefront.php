<?php

declare(strict_types=1);

const VISIBLE_BOOKS = ' FROM books b JOIN categories c ON c.id = b.category_id WHERE b.active = 1 AND c.active = 1';

function footerContent(): array
{
    $footer = row('SELECT eyebrow, heading, description, quote, copyright, links FROM storefront_footer WHERE id = 1');
    if (!$footer) {
        return [
            'eyebrow' => 'Behind the pages', 'heading' => 'Writing is a way of paying attention.',
            'description' => 'moneyauraa.com EBOOKS is a space for independent books and meaningful ideas. Every edition is a small invitation to pause, explore and see the world differently.',
            'quote' => '“There is always another world waiting between the pages.”',
            'copyright' => checkoutMode() === '' ? '© moneyauraa.com EBOOKS · Concept bookstore | Sample catalogue and simulated checkout'
                : '© moneyauraa.com EBOOKS',
            'links' => [['label' => 'Explore the books', 'url' => '#books']],
        ];
    }
    $footer->links = array_values(array_filter(json_decode($footer->links, true) ?: [], static fn ($link) =>
        is_array($link) && is_string($link['label'] ?? null) && is_string($link['url'] ?? null) && safeLink($link['url'])));
    return (array) $footer;
}

function bookRows(array $records): array
{
    foreach ($records as $record) {
        $record->category = (object) ['name' => $record->category_name];
    }
    return $records;
}

function initials(string $name): string
{
    $words = array_slice(preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 2);
    return implode('', array_map(static fn ($word) => mb_substr($word, 0, 1), $words));
}

function activeLanding(): ?object
{
    $landing = row('SELECT * FROM landing_content WHERE active = 1 ORDER BY id DESC LIMIT 1');
    if ($landing && !safeLink($landing->button_link)) {
        $landing->button_link = '#books';
    }
    return $landing;
}

function showStorefront(): void
{
    $categories = rows('SELECT * FROM categories WHERE active = 1 ORDER BY display_order, id');
    $books = bookRows(rows('SELECT b.*, c.name AS category_name'.VISIBLE_BOOKS.' ORDER BY b.display_order, b.id'));
    $landing = activeLanding();
    $author = row('SELECT * FROM authors WHERE active = 1 ORDER BY display_order, id LIMIT 1');
    $footer = (object) footerContent();
    $notices = rows('SELECT p.display_name AS name, b.title FROM verified_purchases p
        JOIN books b ON b.id = p.book_id JOIN categories c ON c.id = b.category_id
        WHERE b.active = 1 AND c.active = 1 AND p.verified_at <= UTC_TIMESTAMP()
        ORDER BY p.verified_at DESC, p.id DESC LIMIT 20');
    $checkout = ['mode' => checkoutMode()];
    if ($checkout['mode'] !== '') {
        $checkout['deliveryConfigured'] = checkoutMailConfigured($checkout['mode']);
        sessionInit();
        $checkout['token'] = $_SESSION['checkout_csrf'] ??= bin2hex(random_bytes(32));
        session_write_close();
    }
    page('storefront', compact('categories', 'books', 'landing', 'author', 'footer', 'notices', 'checkout'));
}

function showPublicImage(string $filename): void
{
    if (!row('SELECT b.id'.VISIBLE_BOOKS.' AND b.cover_image = ? LIMIT 1', [$filename])
        && activeLanding()?->book_image !== $filename
        && !row('SELECT id FROM authors WHERE photo = ? AND active = 1 LIMIT 1', [$filename])) {
        fail(404, 'Image not found.');
    }
    sendMedia('images', $filename);
}

function imageUrl(?string $file): ?string
{
    return $file ? '/api/media/images/'.rawurlencode($file) : null;
}

function publicFields(object $record, array $keys): array
{
    $fields = array_intersect_key((array) $record, array_flip($keys));
    foreach (['created_at', 'updated_at'] as $field) {
        if (isset($fields[$field])) {
            $fields[$field] = (new DateTimeImmutable($fields[$field]))->format('Y-m-d\TH:i:s.u\Z');
        }
    }
    return $fields;
}

function publicBook(object $book): array
{
    return publicFields($book, ['id', 'title', 'category_id', 'description', 'display_order', 'created_at', 'updated_at'])
        + ['active' => true, 'category_name' => $book->category_name, 'price' => $book->price_cents / 100,
            'cover_url' => imageUrl($book->cover_image)];
}

function searchPattern(string $value): string
{
    return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
}

function showCatalog(string $resource, ?int $id = null): void
{
    switch ($resource) {
        case 'books':
            if ($id !== null) {
                $book = row('SELECT b.*, c.name AS category_name'.VISIBLE_BOOKS.' AND b.id = ?', [$id]);
                if (!$book) {
                    fail(404, 'Book not found.');
                }
                jsonResponse(publicBook($book));
                return;
            }
            $page = integerField($_GET['page'] ?? 1, 1, 1000000, 'page');
            $size = integerField($_GET['page_size'] ?? 20, 1, 100, 'page size');
            $search = textField($_GET, 'search', 200);
            $query = VISIBLE_BOOKS;
            $values = [];
            if ($search !== '') {
                $query .= " AND (b.title LIKE ? ESCAPE '!' OR b.description LIKE ? ESCAPE '!')";
                $values = [searchPattern($search), searchPattern($search)];
            }
            if (isset($_GET['category_id'])) {
                $query .= ' AND b.category_id = ?';
                $values[] = integerField($_GET['category_id'], 1, PHP_INT_MAX, 'category');
            }
            $total = (int) sql('SELECT COUNT(*)'.$query, $values)->fetchColumn();
            $books = rows('SELECT b.*, c.name AS category_name'.$query.' ORDER BY b.display_order, b.id LIMIT ? OFFSET ?',
                [...$values, $size, ($page - 1) * $size]);
            jsonResponse(['items' => array_map('publicBook', $books), 'total' => $total]);
            return;
        case 'categories':
            jsonResponse(array_map(static fn ($category) =>
                publicFields($category, ['id', 'name', 'description', 'display_order', 'created_at', 'updated_at']) + ['active' => true],
                rows('SELECT * FROM categories WHERE active = 1 ORDER BY display_order, id')));
            return;
        case 'authors':
            jsonResponse(array_map(static fn ($author) =>
                publicFields($author, ['id', 'name', 'bio']) + ['image_url' => imageUrl($author->photo)],
                rows('SELECT * FROM authors WHERE active = 1 ORDER BY display_order, id')));
            return;
        case 'landing-page':
            $entry = activeLanding();
            jsonResponse($entry ? publicFields($entry, ['id', 'heading', 'subheading', 'description', 'book_title', 'button_text',
                'button_link', 'created_at', 'updated_at']) + ['active' => true, 'image_url' => imageUrl($entry->book_image)] : null);
            return;
        case 'footer':
            jsonResponse(footerContent());
    }
}
