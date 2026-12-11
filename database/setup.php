<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__.'/../app/runtime.php';
date_default_timezone_set('UTC');

$command = $argv[1] ?? 'schema';
if (!in_array($command, ['schema', 'seed', 'admin:create'], true)) {
    fwrite(STDERR, "Usage: php database/setup.php [schema|seed|admin:create username]\n");
    exit(1);
}

try {
    if ($command === 'schema') {
        foreach (explode(';', file_get_contents(__DIR__.'/schema.sql')) as $statement) {
            if (trim($statement) !== '') {
                db()->exec($statement);
            }
        }
        $hasPhone = (int) db()->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_orders' AND COLUMN_NAME = 'buyer_phone'")->fetchColumn();
        if (!$hasPhone) {
            db()->exec('ALTER TABLE sales_orders ADD COLUMN buyer_phone VARCHAR(32) NULL AFTER buyer_email');
        }
        echo "Database schema is ready.\n";
        exit;
    }
    if ($command === 'seed') {
        $catalog = json_decode(file_get_contents(__DIR__.'/seeders/catalog.json'), true, flags: JSON_THROW_ON_ERROR);
        db()->beginTransaction();
        foreach ($catalog as $table => $records) {
            foreach ($records as $record) {
                foreach (['created_at', 'updated_at'] as $field) {
                    if (isset($record[$field])) {
                        $record[$field] = (new DateTimeImmutable($record[$field]))->format('Y-m-d H:i:s');
                    }
                }
                try {
                    insertRow($table, $record);
                } catch (PDOException $error) {
                    if (($error->errorInfo[1] ?? null) !== 1062) {
                        throw $error;
                    }
                }
            }
        }
        db()->commit();
        echo "Catalog seed is ready.\n";
        exit;
    }

    $username = $argv[2] ?? '';
    if (!preg_match('/\A[A-Za-z0-9_.-]{1,100}\z/', $username)) {
        throw new RuntimeException('Provide a username using letters, numbers, dots, underscores or hyphens.');
    }
    $password = getenv('STORE_ADMIN_PASSWORD');
    if ($password === false) {
        if (stream_isatty(STDIN)) {
            throw new RuntimeException('Set STORE_ADMIN_PASSWORD for this process, or pipe the password to standard input.');
        }
        $password = rtrim(fgets(STDIN) ?: '', "\r\n");
    }
    if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new RuntimeException('Use an admin password between 12 and 72 bytes.');
    }
    insertRow('users', [
        'username' => $username, 'name' => $username, 'email' => $username.'@local.invalid',
        'password' => password_hash($password, PASSWORD_BCRYPT),
        'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
    ]);
    echo "Administrator created.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
