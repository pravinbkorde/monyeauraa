<?php

declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $staticPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_string($staticPath)
        && preg_match('~\A/(?:assets/[A-Za-z0-9_./-]+|[A-Za-z0-9_-]+)\.(?:css|js|ico|svg|png|jpg|jpeg|gif|webp|woff2?|txt)\z~i', $staticPath)
        && !in_array('..', explode('/', $staticPath), true)
        && is_file(__DIR__.$staticPath)) {
        return false;
    }
}

require __DIR__.'/../app/runtime.php';
require ROOT.'/app/payments.php';
require ROOT.'/app/purchase-mail.php';
require ROOT.'/app/storefront.php';
require ROOT.'/app/admin.php';

date_default_timezone_set('UTC');
header('X-Content-Type-Options: nosniff');
$path = requestPath();
$api = str_starts_with($path, '/api/');
$method = $_SERVER['REQUEST_METHOD'];
$safe = in_array($method, ['GET', 'HEAD'], true);

try {
    if ($method === 'POST' && in_array($path, ['/api/checkout/orders', '/api/checkout/confirm', '/api/webhooks/razorpay'], true)) {
        header('Cache-Control: no-store');
        jsonResponse(match ($path) {
            '/api/checkout/orders' => checkoutCreate(),
            '/api/checkout/confirm' => checkoutConfirm(),
            '/api/webhooks/razorpay' => razorpayWebhook(),
        }, $path === '/api/checkout/orders' ? 201 : 200);
        return;
    }
    if ($safe && $path === '/up') {
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'OK';
        return;
    }
    if ($safe && $path === '/') {
        showStorefront();
        return;
    }
    if ($safe && preg_match('~\A/(?:api/)?media/images/([A-Za-z0-9_.-]+)\z~', $path, $match)) {
        showPublicImage($match[1]);
        return;
    }
    if ($safe && preg_match('~\A/api/(?:(books)(?:/([0-9]+))?|(categories|landing-page|authors|footer))\z~', $path, $match)) {
        showCatalog($match[1] ?: $match[3], isset($match[2]) && $match[2] !== '' ? (int) $match[2] : null);
        return;
    }

    if (!preg_match('~\A/(?:api/)?admin(?:/|\z)~', $path)) {
        fail(404, 'Page not found.');
    }
    sessionInit();
    header('Cache-Control: private, no-store');
    $admin = adminUser();
    $flash = $_SESSION['flash'] ?? [];
    $GLOBALS['oldInput'] = $_SESSION['old'] ?? [];
    unset($_SESSION['flash'], $_SESSION['old']);

    if ($safe && $path === '/admin/login') {
        if ($admin) {
            redirect('/admin');
        }
        page('admin/login', $flash);
        return;
    }
    if (!$admin && $path !== '/admin/login') {
        if ($safe && !$api) {
            $_SESSION['intended'] = $path;
        }
        redirect('/admin/login');
    }
    if (!$safe) {
        if ($method !== 'POST') {
            fail(405, 'Method not allowed.');
        }
        $token = $_POST['_token'] ?? null;
        if (!is_string($token) || !isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
            fail(419, 'Your form expired. Reload the page and try again.');
        }
        $method = $_POST['_method'] ?? 'POST';
    }

    if ($method === 'POST' && $path === '/admin/login') {
        if ($admin) {
            redirect('/admin');
        }
        loginAdmin();
    }
    if ($safe && $path === '/admin') {
        dashboard($admin, $flash);
        return;
    }
    if ($safe && $path === '/admin/payments') {
        adminPayments($admin, $flash);
        return;
    }
    if ($method === 'POST' && preg_match('~\A/admin/payments/([1-9][0-9]*)/send-pdf\z~', $path, $match)) {
        adminSendPdfEmail((int) $match[1]);
    }
    if ($method === 'POST' && $path === '/admin/logout') {
        logoutAdmin();
    }
    if ($safe && preg_match('~\A/(?:api/)?admin/media/images/([A-Za-z0-9_.-]+)\z~', $path, $match)) {
        sendMedia('images', $match[1]);
        return;
    }
    if ($safe && preg_match('~\A/(?:api/)?admin/books/([0-9]+)/pdf\z~', $path, $match)) {
        $book = findAdminRecord('books', (int) $match[1]);
        sendMedia('pdfs', $book->pdf_file ?? '', $book->pdf_filename ?: 'book.pdf', request('preview') === '1');
        return;
    }
    if ($safe && preg_match('~\A/admin/(password|notifications|footer|email-settings)\z~', $path, $match)) {
        $data = match ($match[1]) {
            'email-settings' => ['mail' => array_diff_key(emailSettings(), ['password' => true])],
            'notifications' => ['books' => rows('SELECT id, title FROM books ORDER BY title')],
            'footer' => ['footer' => (object) footerContent()],
            default => [],
        };
        page('admin/special', ['admin' => $admin, 'page' => $match[1]] + $data + $flash);
        return;
    }
    if ($method === 'POST' && $path === '/admin/password') {
        $password = $_POST['password'] ?? '';
        if (!is_string($password) || !mb_check_encoding($password, 'UTF-8') || mb_strlen($password) < 12
            || strlen($password) > 1024 || str_contains($password, "\0")) {
            invalid('Enter a password with at least 12 characters and at most 1024 bytes.');
        }
        $hash = password_hash($password, strlen($password) <= 72 ? PASSWORD_BCRYPT : PASSWORD_ARGON2ID);
        sql('UPDATE users SET password = ?, legacy_password = NULL, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$hash, $admin->id]);
        logoutAdmin();
    }
    if ($method === 'POST' && $path === '/admin/notifications') {
        savePurchase();
    }
    if ($method === 'POST' && $path === '/admin/email-settings') {
        saveEmailSettings();
    }
    if ($method === 'PUT' && $path === '/admin/footer') {
        saveFooter();
    }
    if (preg_match('~\A/admin/(landing-page|categories|authors|books)(?:/([0-9]+))?\z~', $path, $match)) {
        $section = $match[1];
        $id = isset($match[2]) ? (int) $match[2] : null;
        if ($id === 0) {
            fail(404, 'Record not found.');
        }
        if ($safe) {
            adminRecords($admin, $flash, $section, $id);
            return;
        }
        if (($method === 'POST' && $id === null) || ($method === 'PUT' && $id !== null)) {
            saveAdminRecord($section, $id);
        }
        if ($method === 'DELETE' && $id !== null) {
            deleteAdminRecord($section, $id);
        }
        fail(405, 'Method not allowed.');
    }
    fail(404, 'Page not found.');
} catch (InvalidInput $error) {
    if ($api) {
        jsonResponse(['message' => $error->getMessage()], 422);
        return;
    }
    $_SESSION['flash'] = ['error' => $error->getMessage()];
    $_SESSION['old'] = array_filter(array_diff_key($_POST, array_flip(['_token', 'password', 'smtp_password', 'links'])), 'is_string');
    if ($path === '/admin/footer' && is_array($_POST['links'] ?? null)) {
        $_SESSION['old']['links'] = array_values(array_filter(array_slice($_POST['links'], 0, 20), static fn ($link) =>
            is_array($link) && is_string($link['label'] ?? null) && is_string($link['url'] ?? null)));
    }
    redirect($path.(isset($_POST['_editor']) && $method === 'PUT' ? '?mode=edit' : ''));
} catch (Throwable $error) {
    $status = $error instanceof HttpError ? $error->getCode() : 500;
    if ($status === 500) {
        error_log((string) $error);
    }
    $message = $status === 500 ? 'The site could not complete this request.' : $error->getMessage();
    if ($api) {
        jsonResponse(['message' => $message], $status);
    } else {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $message;
    }
}
