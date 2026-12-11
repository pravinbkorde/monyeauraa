<?php

declare(strict_types=1);

const ADMIN_SECTIONS = [
    'landing-page' => ['landing_content', 'Landing page', 'heading', 'book_image'],
    'categories' => ['categories', 'Categories', 'name', null],
    'authors' => ['authors', 'Authors', 'name', 'photo'],
    'books' => ['books', 'Books', 'title', 'cover_image'],
];

function adminUser(): ?object
{
    if (!isset($_SESSION['admin_id'], $_SESSION['password_stamp'])) {
        return null;
    }
    $user = row('SELECT id, username, password FROM users WHERE id = ? AND username IS NOT NULL', [$_SESSION['admin_id']]);
    return $user && hash_equals($_SESSION['password_stamp'], hash('sha256', $user->password)) ? $user : null;
}

function legacyMatches(?string $hash, string $password): bool
{
    $parts = explode('$', $hash ?? '');
    if (count($parts) !== 3 || $parts[0] !== 'pbkdf2_sha256') {
        return false;
    }
    $salt = base64_decode($parts[1], true);
    return $salt !== false && strlen($salt) === 16
        && hash_equals($parts[2], base64_encode(hash_pbkdf2('sha256', $password, $salt, 600000, 32, true)));
}

function loginAdmin(): never
{
    $username = textField($_POST, 'username', 255, true);
    $password = $_POST['password'] ?? '';
    if (!is_string($password) || $password === '' || strlen($password) > 4096 || str_contains($password, "\0")) {
        invalid('Invalid username or password.');
    }
    $identity = hash('sha256', mb_strtolower($username));
    $address = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
    $keys = [$address, hash('sha256', $address.$identity)];
    foreach ($keys as $key) {
        sql('INSERT INTO admin_login_limits (bucket, attempts, expires_at) VALUES (?, 1, UTC_TIMESTAMP() + INTERVAL 1 MINUTE)
            ON DUPLICATE KEY UPDATE attempts = IF(expires_at <= UTC_TIMESTAMP(), 1, attempts + 1),
            expires_at = IF(expires_at <= UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 1 MINUTE, expires_at)', [$key]);
    }
    if ((int) sql('SELECT MAX(attempts) FROM admin_login_limits WHERE bucket IN (?, ?)', $keys)->fetchColumn() > 10) {
        fail(429, 'Too many sign-in attempts. Try again in one minute.');
    }
    if (random_int(1, 100) === 1) {
        sql('DELETE FROM admin_login_limits WHERE expires_at <= UTC_TIMESTAMP()');
    }
    $user = row('SELECT id, password, legacy_password FROM users WHERE username = ?', [$username]);
    if (!password_verify($password, $user?->password ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.')) {
        if (!$user || !legacyMatches($user->legacy_password, $password)) {
            invalid('Invalid username or password.');
        }
        $replacement = strlen($password) <= 72 ? password_hash($password, PASSWORD_BCRYPT) : password_hash($password, PASSWORD_ARGON2ID);
        if (sql('UPDATE users SET password = ?, legacy_password = NULL, updated_at = UTC_TIMESTAMP()
            WHERE id = ? AND password = ? AND legacy_password = ?', [$replacement, $user->id, $user->password, $user->legacy_password])->rowCount() !== 1) {
            invalid('Sign-in changed. Please try again.');
        }
        $user->password = $replacement;
    } elseif (!$user) {
        invalid('Invalid username or password.');
    }
    sql('DELETE FROM admin_login_limits WHERE bucket = ?', [$keys[1]]);
    $target = $_SESSION['intended'] ?? '/admin';
    session_regenerate_id(true);
    $_SESSION = ['admin_id' => $user->id, 'password_stamp' => hash('sha256', $user->password)];
    redirect($target);
}

function logoutAdmin(): never
{
    $_SESSION = [];
    session_regenerate_id(true);
    redirect('/admin/login');
}

function dashboard(object $admin, array $flash): void
{
    $bookTotal = (int) sql('SELECT COUNT(*) FROM books')->fetchColumn();
    $activeBooks = (int) sql('SELECT COUNT(*) FROM books WHERE active = 1')->fetchColumn();
    $activeShare = $bookTotal ? (int) round(100 * $activeBooks / $bookTotal) : 0;
    $counts = [
        ['Total books', $bookTotal, 'library', 'blue'],
        ['Categories', sql('SELECT COUNT(*) FROM categories')->fetchColumn(), 'tags', 'purple'],
        ['Active books', $activeBooks, 'circle-check', 'teal'],
        ['Inactive books', $bookTotal - $activeBooks, 'layers', 'amber'],
    ];
    $books = datedRecords(bookRows(rows('SELECT b.*, c.name AS category_name FROM books b
        JOIN categories c ON c.id = b.category_id ORDER BY b.created_at DESC, b.id DESC LIMIT 5')));
    $salesMode = adminSalesMode();
    $sales = row("SELECT COUNT(*) AS orders, COUNT(captured_at) AS paid,
        COALESCE(SUM(CASE WHEN captured_at IS NOT NULL THEN amount_paise ELSE 0 END), 0) AS gross,
        COALESCE(SUM(refunded_paise), 0) AS refunds,
        COALESCE(SUM(status = 'failed'), 0) AS failed,
        COALESCE(SUM(delivery_status IN ('queued','retry','sending')), 0) AS delivery_pending,
        COALESCE(SUM(delivery_status IN ('failed','uncertain')), 0) AS delivery_attention
        FROM sales_orders WHERE mode = ?", [$salesMode]);
    $topBooks = rows("SELECT i.book_id, MAX(i.title) AS title, COUNT(*) AS units
        FROM sales_items i JOIN sales_orders o ON o.id = i.order_id
        WHERE o.mode = ? AND o.status IN ('captured','partially_refunded')
        GROUP BY i.book_id ORDER BY units DESC, i.book_id LIMIT 5", [$salesMode]);
    page('admin/dashboard', compact('admin', 'books', 'counts', 'bookTotal', 'activeBooks', 'activeShare',
        'sales', 'salesMode', 'topBooks') + $flash);
}

function adminSalesMode(): string
{
    return request('mode', setting('RAZORPAY_MODE', 'test')) === 'live' ? 'live' : 'test';
}

function salesAmount(int|string $paise): string
{
    return '₹'.number_format((int) $paise / 100, 2);
}

function adminDateTime(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
    return $date
        ? $date->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('M j, Y g:i A').' IST'
        : $value;
}

function adminPayments(object $admin, array $flash): void
{
    $salesMode = adminSalesMode();
    $statuses = ['creating', 'created', 'setup_failed', 'authorized', 'failed', 'captured', 'partially_refunded', 'refunded'];
    $filter = request('status');
    $where = ' WHERE mode = ?';
    $values = [$salesMode];
    if (in_array($filter, $statuses, true)) {
        $where .= ' AND status = ?';
        $values[] = $filter;
    }
    $current = min(100000, max(1, (int) request('page', '1')));
    $orders = rows('SELECT * FROM sales_orders'.$where.' ORDER BY id DESC LIMIT 25 OFFSET ?', [...$values, ($current - 1) * 25]);
    $total = (int) sql('SELECT COUNT(*) FROM sales_orders'.$where, $values)->fetchColumn();
    $orderId = (int) request('order');
    $detail = $orderId > 0 ? row('SELECT * FROM sales_orders WHERE id = ? AND mode = ?', [$orderId, $salesMode]) : null;
    $items = $paymentEvents = $deliveryEvents = [];
    if ($detail) {
        $items = rows('SELECT title, price_paise FROM sales_items WHERE order_id = ? ORDER BY id', [$detail->id]);
        $paymentEvents = rows('SELECT event_type, payment_id, status, created_at FROM sales_payment_events
            WHERE order_id = ? ORDER BY id DESC', [$detail->id]);
        $deliveryEvents = rows('SELECT attempt, status, recipient, detail, created_at FROM sales_email_attempts
            WHERE order_id = ? ORDER BY attempt DESC', [$detail->id]);
    }
    page('admin/payments', compact('admin', 'salesMode', 'statuses', 'filter', 'current', 'total', 'orders',
        'detail', 'items', 'paymentEvents', 'deliveryEvents') + $flash);
}

function adminSendPdfEmail(int $orderId): never
{
    $order = row('SELECT mode FROM sales_orders WHERE id = ?', [$orderId]);
    if (!$order) {
        fail(404, 'Order not found.');
    }
    $location = '/admin/payments?mode='.$order->mode.'&order='.$orderId;
    $config = emailSettings();
    if (!extension_loaded('curl') || !checkoutMailConfigured($order->mode, $config)) {
        $_SESSION['flash'] = ['error' => 'Configure email delivery for this order mode in Email Settings.'];
        redirect($location);
    }
    $delivery = claimDelivery($order->mode === 'test', $orderId);
    if (!$delivery) {
        $_SESSION['flash'] = ['error' => 'This order cannot be sent now. Check its payment and delivery status.'];
        redirect($location);
    }
    session_write_close();
    deliverPurchase($delivery, $config);
    redirect($location);
}

function datedRecords(array $records): array
{
    foreach ($records as $record) {
        foreach (['created_at', 'updated_at'] as $field) {
            $record->$field = isset($record->$field) ? new DateTimeImmutable($record->$field) : null;
        }
    }
    return $records;
}

function findAdminRecord(string $table, int $id, bool $lock = false): object
{
    $record = row("SELECT * FROM `$table` WHERE id = ?".($lock ? ' FOR UPDATE' : ''), [$id]);
    if (!$record) {
        fail(404, 'Record not found.');
    }
    return $record;
}

function adminRecords(object $admin, array $flash, string $section, ?int $id): void
{
    [$table, $label, $name, $image] = ADMIN_SECTIONS[$section];
    $isBook = $section === 'books';
    $query = $isBook ? ' FROM books b JOIN categories c ON c.id = b.category_id WHERE 1 = 1' : " FROM `$table` WHERE 1 = 1";
    $values = [];
    if ($isBook) {
        if (request('search') !== '') {
            $query .= " AND b.title LIKE ? ESCAPE '!'";
            $values[] = searchPattern(mb_substr(request('search'), 0, 200));
        }
        if (filter_var(request('category_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            $query .= ' AND b.category_id = ?';
            $values[] = (int) request('category_id');
        }
        if (in_array(request('status'), ['active', 'inactive'], true)) {
            $query .= ' AND b.active = ?';
            $values[] = request('status') === 'active';
        }
    }
    $sort = ['title' => 'b.title', 'price' => 'b.price_cents'][request('sort')] ?? null;
    $direction = request('direction') === 'desc' ? 'DESC' : 'ASC';
    $order = match (true) {
        $isBook && $sort !== null => "$sort $direction, b.id",
        $isBook => 'b.display_order, b.id',
        $section === 'landing-page' => 'id DESC',
        default => 'display_order, id',
    };
    $size = $isBook ? 10 : 500;
    $currentPage = max(1, min(1000000, (int) request('page', '1')));
    $total = (int) sql('SELECT COUNT(*)'.$query, $values)->fetchColumn();
    $offset = ($currentPage - 1) * $size;
    $lastPage = max(1, (int) ceil($total / $size));
    $queryPage = static fn (int $page): string => '/admin/'.$section.'?'.http_build_query(
        array_replace(array_intersect_key($_GET, array_flip(['search', 'category_id', 'status', 'sort', 'direction'])), ['page' => $page]));
    $previousPage = $currentPage > 1 ? $queryPage($currentPage - 1) : '';
    $nextPage = $currentPage < $lastPage ? $queryPage($currentPage + 1) : '';
    $records = rows(($isBook ? 'SELECT b.*, c.name AS category_name' : 'SELECT *').$query." ORDER BY $order LIMIT ? OFFSET ?",
        [...$values, $size, $offset]);
    $categories = $isBook ? rows('SELECT * FROM categories ORDER BY display_order, id') : [];
    $record = $id ? findAdminRecord($table, $id) : null;
    if ($isBook) {
        $records = bookRows($records);
        if ($record) {
            $record->category = row('SELECT name FROM categories WHERE id = ?', [$record->category_id]);
        }
    }
    datedRecords($records);
    if ($record) {
        datedRecords([$record]);
    }
    page('admin/records', compact('admin', 'section', 'label', 'name', 'image', 'records', 'record', 'categories',
        'currentPage', 'lastPage', 'offset', 'total', 'previousPage', 'nextPage') + $flash);
}

function recordValues(string $section): array
{
    $values = match ($section) {
        'books' => [
            'title' => textField($_POST, 'title', 255, true),
            'description' => textField($_POST, 'description', 10000),
            'category_id' => integerField($_POST['category_id'] ?? null, 1, PHP_INT_MAX, 'category'),
        ],
        'authors' => ['name' => textField($_POST, 'name', 255, true), 'bio' => textField($_POST, 'bio', 10000)],
        'categories' => ['name' => textField($_POST, 'name', 255, true), 'description' => textField($_POST, 'description', 10000)],
        'landing-page' => [
            'heading' => textField($_POST, 'heading', 255, true), 'subheading' => textField($_POST, 'subheading', 255),
            'description' => textField($_POST, 'description', 10000), 'book_title' => textField($_POST, 'book_title', 255, true),
            'button_text' => textField($_POST, 'button_text', 255, true), 'button_link' => textField($_POST, 'button_link', 2048, true),
        ],
    };
    $values['active'] = ($_POST['active'] ?? null) === '1';
    if ($section !== 'landing-page') {
        $values['display_order'] = integerField($_POST['display_order'] ?? null, 0, 1000000, 'display order');
    }
    if ($section === 'categories') {
        $values['normalized_name'] = mb_strtolower($values['name']);
    }
    if ($section === 'landing-page' && !safeLink($values['button_link'])) {
        invalid('Enter a valid website link.');
    }
    if ($section === 'books') {
        $price = textField($_POST, 'price', 32, true);
        if (!preg_match('/\A\d{1,7}(?:\.\d{1,2})?\z/', $price)) {
            invalid('Enter a price from 0 to 9999999.99 with up to two decimal places.');
        }
        if (!row('SELECT id FROM categories WHERE id = ?', [$values['category_id']])) {
            invalid('Select an existing category.');
        }
        $values['price_cents'] = (int) round((float) $price * 100);
    }
    return $values;
}

function upload(string $field, string $directory, array $allowed, int $maxBytes): ?array
{
    $file = $_FILES[$field] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > $maxBytes) {
        invalid("Upload a valid $field within the size limit.");
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        invalid("This file type is not allowed for $field.");
    }
    $filename = bin2hex(random_bytes(20)).'.'.$allowed[$mime];
    $target = mediaPath($directory, $filename);
    $folder = dirname($target);
    if ((!is_dir($folder) && !mkdir($folder, 0770, true) && !is_dir($folder)) || !move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('The uploaded file could not be saved.');
    }
    $original = mb_convert_encoding(basename(str_replace('\\', '/', $file['name'])), 'UTF-8', 'UTF-8');
    return [$filename, mb_substr($original, 0, 255)];
}

function removeMedia(array $files): void
{
    foreach ($files as [$directory, $filename]) {
        $path = $filename ? mediaPath($directory, $filename) : null;
        if ($path && $directory === 'pdfs' && row('SELECT id FROM sales_items WHERE pdf_file = ? LIMIT 1', [$filename])) {
            continue;
        }
        if ($path && is_file($path) && !unlink($path)) {
            error_log('Could not remove an outdated media file.');
        }
    }
}

function saveAdminRecord(string $section, ?int $id): never
{
    [$table, , , $image] = ADMIN_SECTIONS[$section];
    $values = recordValues($section);
    $new = $old = [];
    db()->beginTransaction();
    try {
        $record = $id ? findAdminRecord($table, $id, true) : null;
        if ($image && ($file = upload($image, 'images', IMAGE_TYPES, 5 * 1024 * 1024))) {
            $values[$image] = $file[0];
            $new[] = ['images', $file[0]];
            $old[] = ['images', $record?->$image];
        }
        if ($section === 'books' && ($file = upload('pdf', 'pdfs', ['application/pdf' => 'pdf'], 25 * 1024 * 1024))) {
            [$values['pdf_file'], $values['pdf_filename']] = $file;
            $new[] = ['pdfs', $file[0]];
            $old[] = ['pdfs', $record?->pdf_file];
        }
        $values['updated_at'] = gmdate('Y-m-d H:i:s');
        if ($id) {
            updateRow($table, $id, $values);
        } else {
            insertRow($table, $values + ['created_at' => $values['updated_at']]);
        }
        db()->commit();
    } catch (Throwable $error) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        removeMedia($new);
        if ($section === 'categories' && $error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1062) {
            invalid('A category with that name already exists.');
        }
        throw $error;
    }
    removeMedia($old);
    adminSuccess('/admin/'.$section, 'Record saved.');
}

function deleteAdminRecord(string $section, int $id): never
{
    [$table, , , $image] = ADMIN_SECTIONS[$section];
    db()->beginTransaction();
    try {
        $record = findAdminRecord($table, $id, true);
        sql("DELETE FROM `$table` WHERE id = ?", [$id]);
        db()->commit();
    } catch (Throwable $error) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        if ($section === 'categories' && $error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1451) {
            invalid('This category is assigned to books.');
        }
        throw $error;
    }
    removeMedia([['images', $image ? $record->$image : null], ['pdfs', $record->pdf_file ?? null]]);
    adminSuccess('/admin/'.$section, 'Record deleted.');
}

function adminSuccess(string $path, string $message): never
{
    $_SESSION['flash'] = ['message' => $message];
    redirect($path);
}

function saveEmailSettings(): never
{
    $current = emailSettings();
    $config = [
        'url' => textField($_POST, 'url', 512, true),
        'username' => textField($_POST, 'username', 254),
        'from' => textField($_POST, 'from', 254, true),
        'test_recipient' => textField($_POST, 'test_recipient', 254),
        'subject' => textField($_POST, 'subject', 160),
        'body' => textField($_POST, 'body', 5000),
    ];
    $password = $_POST['smtp_password'] ?? '';
    if (preg_match('/[\x00-\x1f\x7f]/', $config['subject'])) {
        invalid('Enter the email subject on one line.');
    }
    if (!smtpServerValid($config['url']) || !filter_var($config['from'], FILTER_VALIDATE_EMAIL)
        || ($config['test_recipient'] !== '' && !filter_var($config['test_recipient'], FILTER_VALIDATE_EMAIL))) {
        invalid('Enter an SMTP server URL and valid email addresses.');
    }
    if (!is_string($password) || strlen($password) > 1024 || str_contains($password, "\0") || !mb_check_encoding($password, 'UTF-8')) {
        invalid('Enter a valid SMTP password of at most 1024 bytes.');
    }
    $config['password'] = $config['username'] === '' ? '' : ($password !== '' ? $password : ($current['password'] ?? ''));
    $dir = storagePath();
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Unable to create private mail configuration directory.');
    }
    $temp = $dir.'/'.bin2hex(random_bytes(16)).'.tmp';
    try {
        $encoded = json_encode($config, JSON_THROW_ON_ERROR);
        if (file_put_contents($temp, $encoded) !== strlen($encoded)) {
            throw new RuntimeException('Unable to write mail settings.');
        }
        chmod($temp, 0600);
        if (!rename($temp, $dir.'/email-settings.json')) {
            throw new RuntimeException('Unable to publish mail settings.');
        }
    } finally {
        if (is_file($temp)) {
            unlink($temp);
        }
    }
    adminSuccess('/admin/email-settings', 'Email settings saved.');
}

function saveFooter(): never
{
    $values = [
        'eyebrow' => textField($_POST, 'eyebrow', 255), 'heading' => textField($_POST, 'heading', 255, true),
        'description' => textField($_POST, 'description', 10000), 'quote' => textField($_POST, 'quote', 10000),
        'copyright' => textField($_POST, 'copyright', 10000),
    ];
    $submitted = $_POST['links'] ?? [];
    if (!is_array($submitted) || count($submitted) > 20) {
        invalid('Enter up to 20 footer links.');
    }
    $links = [];
    foreach ($submitted as $link) {
        if (!is_array($link)) {
            invalid('Enter a valid footer link.');
        }
        $label = textField($link, 'label', 160);
        $url = textField($link, 'url', 2048);
        if ($label === '' && $url === '') {
            continue;
        }
        if ($label === '' || !safeLink($url)) {
            invalid('Each footer link needs a label and a valid URL.');
        }
        $links[] = compact('label', 'url');
    }
    $values['links'] = json_encode($links, JSON_THROW_ON_ERROR);
    sql('INSERT INTO storefront_footer (id, eyebrow, heading, description, quote, copyright, links)
        VALUES (1, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE eyebrow = ?, heading = ?,
        description = ?, quote = ?, copyright = ?, links = ?', [...array_values($values), ...array_values($values)]);
    adminSuccess('/admin/footer', 'Footer saved.');
}

function savePurchase(): never
{
    $book = integerField($_POST['book_id'] ?? null, 1, PHP_INT_MAX, 'book');
    $name = textField($_POST, 'display_name', 80, true);
    $reference = textField($_POST, 'reference', 255, true);
    if (!in_array($_POST['confirmed'] ?? null, ['on', '1', 'yes', 'true'], true) || !row('SELECT id FROM books WHERE id = ?', [$book])) {
        invalid('Select a book and confirm the purchase.');
    }
    try {
        sql('INSERT INTO verified_purchases (book_id, display_name, reference, verified_at) VALUES (?, ?, ?, UTC_TIMESTAMP())', [$book, $name, $reference]);
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) !== 1062) {
            throw $error;
        }
        invalid('This purchase reference already exists.');
    }
    adminSuccess('/admin/notifications', 'Verified purchase saved.');
}
