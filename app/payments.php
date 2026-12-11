<?php

declare(strict_types=1);

const MAX_ORDER_PDF_BYTES = 18 * 1024 * 1024;

function razorpayMode(): string
{
    $mode = setting('RAZORPAY_MODE', 'test');
    $key = setting('RAZORPAY_KEY_ID');
    if (!extension_loaded('curl') || !in_array($mode, ['test', 'live'], true)
        || !preg_match('/\Arzp_'.preg_quote($mode, '/').'_[A-Za-z0-9]+\z/', $key)
        || setting('RAZORPAY_KEY_SECRET') === ''
        || ($mode === 'live' && setting('RAZORPAY_WEBHOOK_SECRET') === '')) {
        return '';
    }
    return $mode;
}

function checkoutMode(): string
{
    $mode = razorpayMode();
    return $mode === 'live' && !checkoutMailConfigured($mode) ? '' : $mode;
}

function checkoutMailConfigured(string $mode, ?array $config = null): bool
{
    $config ??= emailSettings();
    return smtpServerValid($config['url'] ?? '') && filter_var($config['from'] ?? '', FILTER_VALIDATE_EMAIL)
        && ($mode !== 'test' || filter_var($config['test_recipient'] ?? '', FILTER_VALIDATE_EMAIL));
}

function paymentSignatureMatches(string $data, string $signature, string $secret): bool
{
    return $secret !== '' && hash_equals(hash_hmac('sha256', $data, $secret), $signature);
}

function gatewayId(mixed $value, string $prefix): bool
{
    return is_string($value) && preg_match('/\A'.preg_quote($prefix, '/').'_[A-Za-z0-9]{1,60}\z/', $value) === 1;
}

function razorpay(string $path, ?array $data = null): array
{
    $request = curl_init('https://api.razorpay.com/v1/'.$path);
    $options = [
        CURLOPT_USERPWD => setting('RAZORPAY_KEY_ID').':'.setting('RAZORPAY_KEY_SECRET'),
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json'],
    ];
    if ($data !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = json_encode($data, JSON_THROW_ON_ERROR);
    }
    if (setting('CURL_CA_BUNDLE') !== '') {
        $options[CURLOPT_CAINFO] = setting('CURL_CA_BUNDLE');
    }
    curl_setopt_array($request, $options);
    $body = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    curl_close($request);
    if (!is_string($body) || $status < 200 || $status >= 300) {
        error_log('Razorpay request failed (HTTP '.$status.').');
        if ($status === 401) {
            fail(401, 'Payment service authentication failed.');
        }
        fail(500, 'Payment service is temporarily unavailable.');
    }
    $result = json_decode($body, true);
    if (!is_array($result)) {
        fail(500, 'Payment service sent an invalid response.');
    }
    return $result;
}

function checkoutPayload(int $limit): array
{
    $raw = file_get_contents('php://input', false, null, 0, $limit + 1);
    $data = is_string($raw) && strlen($raw) <= $limit ? json_decode($raw, true) : null;
    if (!is_array($data)) {
        fail(400, 'Invalid request body.');
    }
    return $data;
}

function checkoutCreate(): array
{
    $mode = checkoutMode();
    if ($mode === '') {
        fail(503, 'Online checkout is unavailable.');
    }
    $data = checkoutPayload(8192);
    sessionInit();
    $token = $data['token'] ?? null;
    if (!is_string($token) || !isset($_SESSION['checkout_csrf']) || !hash_equals($_SESSION['checkout_csrf'], $token)) {
        fail(419, 'Reload the storefront and try again.');
    }
    session_write_close();
    $bucket = hash('sha256', 'checkout:'.($_SERVER['REMOTE_ADDR'] ?? ''));
    sql('INSERT INTO admin_login_limits (bucket, attempts, expires_at)
        VALUES (?, 1, UTC_TIMESTAMP() + INTERVAL 1 MINUTE)
        ON DUPLICATE KEY UPDATE attempts = IF(expires_at <= UTC_TIMESTAMP(), 1, attempts + 1),
        expires_at = IF(expires_at <= UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 1 MINUTE, expires_at)', [$bucket]);
    if ((int) sql('SELECT attempts FROM admin_login_limits WHERE bucket = ?', [$bucket])->fetchColumn() > 15) {
        fail(429, 'Too many checkout requests. Try again in a minute.');
    }
    $name = textField($data, 'name', 160, true);
    $email = textField($data, 'email', 254, true);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        invalid('Enter a valid delivery email address.');
    }
    $phone = textField($data, 'phone', 32, true);
    if (!preg_match('/\A\+?[0-9][0-9 ()-]{6,30}\z/', $phone)) {
        invalid('Enter a valid mobile number.');
    }
    $books = $data['books'] ?? [];
    if (!is_array($books) || !array_is_list($books) || count($books) < 1 || count($books) > 10) {
        invalid('Select one to ten different ebooks.');
    }
    $ids = array_values(array_unique(array_map(static fn ($id) => integerField($id, 1, PHP_INT_MAX, 'book'), $books)));
    $orderId = null;
    $receipt = 'ebook_'.bin2hex(random_bytes(15));
    $connection = db();
    $connection->beginTransaction();
    try {
        $markers = implode(',', array_fill(0, count($ids), '?'));
        $items = rows('SELECT b.id, b.title, b.price_cents, b.pdf_file, b.pdf_filename'.VISIBLE_BOOKS.
            " AND b.id IN ($markers) ORDER BY b.id FOR SHARE", $ids);
        if (count($items) !== count($ids)) {
            invalid('A selected ebook is no longer available.');
        }
        $amount = $bytes = 0;
        foreach ($items as $item) {
            $path = purchasePdf($item->pdf_file);
            if ($path === null || (int) $item->price_cents < 100) {
                invalid('One or more selected ebooks are unavailable for paid checkout.');
            }
            $bytes += filesize($path);
            $amount += (int) $item->price_cents;
        }
        if ($bytes > MAX_ORDER_PDF_BYTES) {
            invalid('The combined PDF size exceeds the email attachment limit. Try fewer titles.');
        }
        insertRow('sales_orders', [
            'receipt' => $receipt, 'buyer_name' => $name, 'buyer_email' => $email, 'buyer_phone' => $phone, 'amount_paise' => $amount,
            'currency' => 'INR', 'mode' => $mode, 'status' => 'creating',
        ]);
        $orderId = (int) $connection->lastInsertId();
        recordOrderSetup($orderId, $receipt, 'creating');
        foreach ($items as $item) {
            insertRow('sales_items', [
                'order_id' => $orderId, 'book_id' => $item->id, 'title' => $item->title,
                'price_paise' => $item->price_cents, 'pdf_file' => $item->pdf_file,
                'pdf_filename' => $item->pdf_filename ?: 'book.pdf',
            ]);
        }
        $connection->commit();
    } catch (Throwable $error) {
        $connection->rollBack();
        throw $error;
    }
    try {
        $gateway = razorpay('orders', ['amount' => $amount, 'currency' => 'INR', 'receipt' => $receipt, 'partial_payment' => false]);
        if (!gatewayId($gateway['id'] ?? null, 'order') || ($gateway['amount'] ?? null) !== $amount || ($gateway['currency'] ?? null) !== 'INR') {
            fail(500, 'Payment service returned an invalid order.');
        }
        updateRow('sales_orders', $orderId, ['gateway_order_id' => $gateway['id'], 'status' => 'created']);
        recordOrderSetup($orderId, $receipt, 'created');
    } catch (Throwable $error) {
        updateRow('sales_orders', $orderId, ['status' => 'setup_failed']);
        recordOrderSetup($orderId, $receipt, 'setup_failed');
        throw $error;
    }
    return ['key' => setting('RAZORPAY_KEY_ID'), 'order_id' => $gateway['id'], 'amount' => $amount,
        'currency' => 'INR', 'name' => $name, 'email' => $email, 'phone' => $phone];
}

function recordOrderSetup(int $orderId, string $receipt, string $status): void
{
    insertRow('sales_payment_events', [
        'order_id' => $orderId, 'event_key' => 'internal:'.$receipt.':'.$status,
        'event_type' => 'order.'.$status, 'status' => $status,
    ]);
}

function paymentMatchesOrder(array $payment, object $order): bool
{
    return ($payment['order_id'] ?? null) === $order->gateway_order_id
        && ($payment['amount'] ?? null) === (int) $order->amount_paise
        && ($payment['currency'] ?? null) === $order->currency;
}

function paymentAttemptState(string $previous, string $current): string
{
    $rank = ['created' => 0, 'authorized' => 1, 'failed' => 2, 'captured' => 3, 'refunded' => 4];
    return ($rank[$current] ?? -1) > ($rank[$previous] ?? -1) ? $current : $previous;
}

function recordGatewayPayment(array $payment, string $eventKey, string $eventType): ?object
{
    $gatewayOrder = $payment['order_id'] ?? null;
    $paymentId = $payment['id'] ?? null;
    $incoming = $payment['status'] ?? null;
    if (!gatewayId($gatewayOrder, 'order') || !gatewayId($paymentId, 'pay')
        || !in_array($incoming, ['created', 'authorized', 'failed', 'captured', 'refunded'], true)) {
        return null;
    }
    $connection = db();
    $connection->beginTransaction();
    try {
        $order = row('SELECT * FROM sales_orders WHERE gateway_order_id = ? FOR UPDATE', [$gatewayOrder]);
        if (!$order || $order->mode !== razorpayMode()) {
            $connection->commit();
            return null;
        }
        if (!paymentMatchesOrder($payment, $order)) {
            fail(409, 'Payment amount or currency does not match the order.');
        }
        if (row('SELECT id FROM sales_payment_events WHERE event_key = ?', [$eventKey])) {
            $connection->commit();
            return $order;
        }
        $attempt = row('SELECT * FROM sales_payments WHERE payment_id = ?', [$paymentId]);
        if ($attempt && (int) $attempt->order_id !== (int) $order->id) {
            fail(409, 'Payment belongs to another order.');
        }
        $refund = max((int) ($attempt->refunded_paise ?? 0),
            min((int) $order->amount_paise, max(0, (int) ($payment['amount_refunded'] ?? 0))));
        $status = paymentAttemptState($attempt->status ?? 'created', $incoming);
        if ($status === 'refunded' && $refund === 0) {
            $refund = (int) $order->amount_paise;
        }
        sql('INSERT INTO sales_payments (payment_id, order_id, status, amount_paise, refunded_paise)
            VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = ?, refunded_paise = ?',
            [$paymentId, $order->id, $status, $order->amount_paise, $refund, $status, $refund]);
        $values = [];
        if (in_array($status, ['captured', 'refunded'], true) && (!$order->captured_payment_id || $order->captured_payment_id === $paymentId)) {
            $refund = max($refund, (int) $order->refunded_paise);
            $fullRefund = $refund >= (int) $order->amount_paise;
            $values = [
                'captured_payment_id' => $paymentId,
                'captured_at' => $order->captured_at ?? gmdate('Y-m-d H:i:s'),
                'refunded_paise' => $refund,
                'status' => $fullRefund ? 'refunded' : ($refund > 0 ? 'partially_refunded' : 'captured'),
            ];
            if ($fullRefund && in_array($order->delivery_status, ['waiting', 'queued', 'retry', 'failed'], true)) {
                $values += ['delivery_status' => 'canceled', 'next_delivery_at' => null];
            } elseif (!$fullRefund && $order->delivery_status === 'waiting') {
                $values += ['delivery_status' => 'queued', 'next_delivery_at' => gmdate('Y-m-d H:i:s')];
            }
        } elseif (!$order->captured_payment_id) {
            $values['status'] = $status === 'failed' && row(
                "SELECT payment_id FROM sales_payments WHERE order_id = ? AND status = 'authorized' LIMIT 1", [$order->id])
                ? 'authorized' : $status;
        }
        if ($values) {
            updateRow('sales_orders', (int) $order->id, $values);
        }
        insertRow('sales_payment_events', [
            'order_id' => $order->id, 'event_key' => $eventKey, 'event_type' => $eventType,
            'payment_id' => $paymentId, 'status' => $incoming,
        ]);
        $connection->commit();
        return (object) array_replace((array) $order, $values);
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}

function checkoutConfirm(): array
{
    $mode = razorpayMode();
    if ($mode === '') {
        fail(503, 'Online checkout is unavailable.');
    }
    $data = checkoutPayload(4096);
    $orderId = $data['razorpay_order_id'] ?? null;
    $paymentId = $data['razorpay_payment_id'] ?? null;
    $signature = $data['razorpay_signature'] ?? null;
    if (!gatewayId($orderId, 'order') || !gatewayId($paymentId, 'pay') || !is_string($signature)) {
        fail(400, 'Invalid payment confirmation.');
    }
    $order = row('SELECT gateway_order_id, mode FROM sales_orders WHERE gateway_order_id = ?', [$orderId]);
    if (!$order || $order->mode !== $mode
        || !paymentSignatureMatches($order->gateway_order_id.'|'.$paymentId, $signature, setting('RAZORPAY_KEY_SECRET'))) {
        fail(400, 'Invalid payment signature.');
    }
    $payment = razorpay('payments/'.$paymentId);
    if (($payment['id'] ?? null) !== $paymentId || ($payment['order_id'] ?? null) !== $orderId) {
        fail(409, 'Payment does not match the checkout order.');
    }
    $key = 'checkout:'.$paymentId.':'.($payment['status'] ?? '').':'.(int) ($payment['amount_refunded'] ?? 0);
    $updated = recordGatewayPayment($payment, $key, 'checkout.confirm');
    if (!$updated) {
        fail(409, 'Could not verify the payment.');
    }
    return ['status' => $updated->status, 'delivery_status' => $updated->delivery_status];
}

function razorpayWebhook(): array
{
    if (razorpayMode() === '' || setting('RAZORPAY_WEBHOOK_SECRET') === '') {
        fail(503, 'Payment webhooks are unavailable.');
    }
    $raw = file_get_contents('php://input', false, null, 0, 262145);
    if (!is_string($raw) || strlen($raw) > 262144 || !paymentSignatureMatches(
        $raw, $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '', setting('RAZORPAY_WEBHOOK_SECRET'))) {
        fail(400, 'Invalid webhook signature.');
    }
    $event = json_decode($raw, true);
    $type = $event['event'] ?? null;
    $eventId = $_SERVER['HTTP_X_RAZORPAY_EVENT_ID'] ?? '';
    if (!is_string($type) || !preg_match('/\A[A-Za-z0-9_-]{1,150}\z/', $eventId)) {
        fail(400, 'Invalid webhook event.');
    }
    if (row('SELECT id FROM sales_payment_events WHERE event_key = ?', ['webhook:'.$eventId])) {
        return ['received' => true];
    }
    if (in_array($type, ['payment.authorized', 'payment.failed', 'payment.captured', 'order.paid'], true)) {
        $payment = $event['payload']['payment']['entity'] ?? null;
    } elseif (in_array($type, ['refund.created', 'refund.processed', 'refund.failed'], true)) {
        $id = $event['payload']['refund']['entity']['payment_id'] ?? null;
        $payment = gatewayId($id, 'pay') ? razorpay('payments/'.$id) : null;
    } else {
        return ['received' => true];
    }
    if (!is_array($payment)) {
        fail(400, 'Invalid webhook payment.');
    }
    recordGatewayPayment($payment, 'webhook:'.$eventId, $type);
    return ['received' => true];
}
