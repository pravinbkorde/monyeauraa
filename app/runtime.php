<?php

declare(strict_types=1);

const ROOT = __DIR__.'/..';

function localSettings(string $file): array
{
    $settings = [];
    foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [] as $line) {
        if (!preg_match('/^\h*([A-Z][A-Z0-9_]+)\h*=\h*(.*)$/', $line, $parts)) {
            continue;
        }
        [, $key, $value] = $parts;
        if (preg_match("~^'([^']*)'\h*(?:#.*)?$~", $value, $quoted)) {
            $settings[$key] = $quoted[1];
        } elseif (preg_match('~^"((?:[^"\\\\]|\\\\.)*)"\h*(?:#.*)?$~', $value, $quoted)) {
            $settings[$key] = preg_replace_callback('~\\\\(["\\\\$nrt])~', static fn ($m) =>
                match ($m[1]) { 'n' => "\n", 'r' => "\r", 't' => "\t", default => $m[1] }, $quoted[1]);
        } else {
            $settings[$key] = rtrim(preg_replace('/(?:^|\h+)#.*$/', '', $value));
        }
    }
    return $settings;
}

function setting(string $key, string $default = ''): string
{
    static $settings;
    $value = getenv($key);
    if ($value !== false) {
        return $value;
    }
    $settings ??= localSettings(ROOT.'/.env');
    return $settings[$key] ?? $default;
}

function db(): PDO
{
    static $connection;
    if ($connection instanceof PDO) {
        return $connection;
    }
    $host = setting('DB_HOST', '127.0.0.1');
    $port = setting('DB_PORT', '3307');
    $name = setting('DB_DATABASE', 'moneyauraa');
    $connection = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",
        setting('DB_USERNAME', 'moneyauraa'), setting('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    $connection->exec("SET time_zone = '+00:00'");
    return $connection;
}

function sql(string $query, array $values = []): PDOStatement
{
    $statement = db()->prepare($query);
    foreach (array_values($values) as $index => $value) {
        $type = match (true) {
            is_int($value) => PDO::PARAM_INT,
            is_bool($value) => PDO::PARAM_BOOL,
            is_null($value) => PDO::PARAM_NULL,
            default => PDO::PARAM_STR,
        };
        $statement->bindValue($index + 1, $value, $type);
    }
    $statement->execute();
    return $statement;
}

function row(string $query, array $values = []): ?object
{
    return sql($query, $values)->fetch() ?: null;
}

function rows(string $query, array $values = []): array
{
    return sql($query, $values)->fetchAll();
}

function insertRow(string $table, array $values): void
{
    $columns = implode(', ', array_map(static fn ($key) => "`$key`", array_keys($values)));
    $markers = implode(', ', array_fill(0, count($values), '?'));
    sql("INSERT INTO `$table` ($columns) VALUES ($markers)", $values);
}

function updateRow(string $table, int $id, array $values): void
{
    $columns = implode(', ', array_map(static fn ($key) => "`$key` = ?", array_keys($values)));
    sql("UPDATE `$table` SET $columns WHERE id = ?", [...array_values($values), $id]);
}

function requestPath(): string
{
    return rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') ?: '/';
}

function request(string $key, string $default = ''): string
{
    return is_string($_GET[$key] ?? null) ? $_GET[$key] : $default;
}

function sessionInit(): void
{
    ini_set('session.use_strict_mode', '1');
    session_name('moneyauraa_session');
    session_set_cookie_params([
        'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

function redirect(string $path): never
{
    header('Location: '.$path, true, 303);
    exit;
}

function csrfField(): string
{
    return '<input type="hidden" name="_token" value="'.e($_SESSION['csrf'] ??= bin2hex(random_bytes(32))).'">';
}

function methodField(string $method): string
{
    return '<input type="hidden" name="_method" value="'.e($method).'">';
}

function old(string $key, mixed $default = ''): mixed
{
    return $GLOBALS['oldInput'][$key] ?? $default;
}

function fail(int $status, string $message): never
{
    throw new HttpError($message, $status);
}

final class HttpError extends RuntimeException
{
}

final class InvalidInput extends RuntimeException
{
}

function invalid(string $message): never
{
    throw new InvalidInput($message);
}

function e(mixed $value): string
{
    return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function htmlJson(mixed $value): string
{
    return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
}

function jsonResponse(mixed $value, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($value, JSON_THROW_ON_ERROR);
}

function cssClasses(array $classes): string
{
    $result = [];
    foreach ($classes as $key => $value) {
        if (is_int($key)) {
            $result[] = $value;
        } elseif ($value) {
            $result[] = $key;
        }
    }
    return implode(' ', $result);
}

function partial(string $template, array $data = []): string
{
    extract($data, EXTR_SKIP);
    ob_start();
    try {
        require ROOT.'/resources/views/'.$template.'.php';
        return ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw $error;
    }
}

function page(string $template, array $data = []): void
{
    $adminPage = str_starts_with($template, 'admin/');
    $data += ['error' => '', 'message' => ''];
    $body = partial($template, $data);
    if ($adminPage) {
        if ($template !== 'admin/login') {
            $body = partial('admin/shell', ['body' => $body] + $data);
        }
        $body = partial('admin/base', ['body' => $body]);
    }
    $head = $adminPage
        ? '<link rel="stylesheet" href="/assets/admin.css"><script src="/assets/admin.js" defer></script>'
        : '<link rel="stylesheet" href="/assets/PurchaseNotification.css"><script src="/assets/storefront.js" defer></script>';
    if (!$adminPage && !empty($data['checkout']['mode'])) {
        $head = '<script src="https://checkout.razorpay.com/v1/checkout.js" defer></script>'.$head;
    }
    echo partial('layout', compact('body', 'head'));
}

function textField(array $input, string $key, int $max, bool $required = false): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        invalid("Enter a valid $key.");
    }
    $value = trim($value);
    if (($required && $value === '') || mb_strlen($value) > $max) {
        invalid("Enter a valid $key (maximum $max characters).");
    }
    return $value;
}

function integerField(mixed $value, int $min, int $max, string $field): int
{
    $number = is_scalar($value) ? filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => $min, 'max_range' => $max],
    ]) : false;
    if ($number === false) {
        invalid("Enter a valid $field.");
    }
    return $number;
}

function safeLink(string $url): bool
{
    return strlen($url) <= 2048 && !preg_match('~[\x00-\x20\\\\]~', $url)
        && (str_starts_with($url, '#') || preg_match('~^/(?!/)~', $url)
            || (preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL)));
}

function storagePath(): string
{
    return setting('STORE_UPLOAD_PATH') ?: ROOT.'/storage/app/private';
}

function mediaPath(string $directory, string $filename): ?string
{
    if (!preg_match('/\A[A-Za-z0-9_.-]+\z/', $filename) || in_array($filename, ['.', '..'], true)) {
        return null;
    }
    return storagePath().'/'.$directory.'/'.$filename;
}

function sendMedia(string $directory, string $filename, string $downloadName = '', bool $inline = true): void
{
    $file = mediaPath($directory, $filename);
    if (!$file || !is_file($file) || is_link($file)) {
        fail(404, 'File not found.');
    }
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($file);
    $allowed = $directory === 'pdfs' ? ['application/pdf'] : array_keys(IMAGE_TYPES);
    if (!in_array($type, $allowed, true)) {
        fail(404, 'File not found.');
    }
    header('Content-Type: '.$type);
    header('Content-Length: '.filesize($file));
    header('Cache-Control: private, no-store');
    if ($downloadName !== '') {
        $downloadName = preg_replace('~[\x00-\x1f\x7f/\\\\%]~', '_', $downloadName);
        header("Content-Disposition: ".($inline ? 'inline' : 'attachment')."; filename=\"book.pdf\"; filename*=UTF-8''".rawurlencode($downloadName));
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        readfile($file);
    }
}

const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
