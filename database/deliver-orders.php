<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__.'/../app/runtime.php';
require ROOT.'/app/payments.php';
require ROOT.'/app/purchase-mail.php';

date_default_timezone_set('UTC');
$max = min(100, max(1, (int) ($argv[1] ?? 20)));
try {
    $config = emailSettings();
    if (!extension_loaded('curl') || !checkoutMailConfigured('live', $config)) {
        throw new RuntimeException('Enable cURL and configure SMTP in Admin → Email Settings before starting delivery.');
    }
    $includeTest = checkoutMailConfigured('test', $config);
    recoverStaleDeliveries();
    $handled = 0;
    while ($handled < $max && ($order = claimDelivery($includeTest))) {
        deliverPurchase($order, $config);
        $handled++;
    }
    echo "Delivery attempts processed: $handled\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
