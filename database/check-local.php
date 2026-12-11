<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (PHP_VERSION_ID < 80200) {
    fwrite(STDERR, "PHP 8.2 or later is required. Found ".PHP_VERSION."\n");
    exit(1);
}

foreach (['pdo_mysql', 'mbstring', 'fileinfo'] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "The PHP extension $extension is required.\n");
        exit(1);
    }
}

$mode = $argv[1] ?? 'runtime';
if ($mode === 'runtime') {
    exit;
}

require __DIR__.'/../app/runtime.php';

try {
    if ($mode === 'counts') {
        foreach (['books', 'categories', 'users', 'verified_purchases'] as $table) {
            echo "$table: ".sql("SELECT COUNT(*) FROM $table")->fetchColumn().PHP_EOL;
        }
    } else {
        sql('SELECT 1 FROM admin_login_limits LIMIT 1');
        echo "Database connection and schema verified.\n";
    }
} catch (PDOException $error) {
    fwrite(STDERR, "MySQL check failed. Confirm the server is running and .env points to an initialized database.\n");
    exit(1);
}
