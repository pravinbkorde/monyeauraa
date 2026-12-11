<?php

declare(strict_types=1);

function purchasePdf(?string $filename): ?string
{
    $path = $filename ? mediaPath('pdfs', $filename) : null;
    return $path && !is_link($path) && is_file($path) && is_readable($path)
        && (new finfo(FILEINFO_MIME_TYPE))->file($path) === 'application/pdf' ? $path : null;
}

const DEFAULT_PURCHASE_SUBJECT = 'Your moneyauraa.com ebooks';
const DEFAULT_PURCHASE_BODY = 'Thank you for your purchase. Your ebook PDFs are attached.';

function purchaseEmail(string $from, string $to, string $reference, array $files, array $config = []): string
{
    if (!filter_var($from, FILTER_VALIDATE_EMAIL) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Invalid sender or recipient address.');
    }
    $boundary = 'ebooks-'.bin2hex(random_bytes(18));
    $domain = substr(strrchr($from, '@'), 1);
    $messageId = hash('sha256', $reference);
    $subject = mb_encode_mimeheader(($config['subject'] ?? '') ?: DEFAULT_PURCHASE_SUBJECT, 'UTF-8', 'B', "\r\n", strlen('Subject: '));
    $body = ($config['body'] ?? '') ?: DEFAULT_PURCHASE_BODY;
    $body = preg_replace('/\r\n|\r|\n/', "\r\n", $body)."\r\n\r\nOrder reference: $reference";
    $message = "From: <$from>\r\nTo: <$to>\r\nSubject: $subject\r\n".
        'Date: '.gmdate('D, d M Y H:i:s').' +0000'."\r\nMessage-ID: <$messageId@$domain>\r\n".
        "MIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$boundary\"\r\n\r\n".
        "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n".
        quoted_printable_encode($body)."\r\n";
    $totalSize = 0;
    foreach ($files as $file) {
        $size = filesize($file['path']);
        if ($size === false || ($totalSize += $size) > MAX_ORDER_PDF_BYTES) {
            throw new RuntimeException('PDF attachments exceed the delivery size limit.');
        }
        $pdf = file_get_contents($file['path']);
        if ($pdf === false) {
            throw new RuntimeException('A purchased PDF could not be read.');
        }
        $filename = rawurlencode($file['name']);
        $message .= "--$boundary\r\nContent-Type: application/pdf\r\nContent-Transfer-Encoding: base64\r\n".
            "Content-Disposition: attachment; filename*=UTF-8''$filename\r\n\r\n".
            chunk_split(base64_encode($pdf), 76, "\r\n");
    }
    return $message."--$boundary--\r\n";
}

final class DeliveryUncertain extends RuntimeException
{
}

function emailSettings(): array
{
    $path = storagePath().'/email-settings.json';
    return is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
}

function smtpServerValid(string $url): bool
{
    $parts = parse_url($url);
    return is_array($parts) && in_array($parts['scheme'] ?? '', ['smtp', 'smtps'], true)
        && !empty($parts['host']) && array_diff(array_keys($parts), ['scheme', 'host', 'port']) === [];
}

function smtpSend(array $config, string $from, string $to, string $message): void
{
    $smtpUrl = $config['url'] ?? '';
    if (!extension_loaded('curl') || !smtpServerValid($smtpUrl)) {
        throw new RuntimeException('SMTP is not configured.');
    }
    $curl = curl_init($smtpUrl);
    $position = 0;
    $options = [
        CURLOPT_USE_SSL => CURLUSESSL_ALL,
        CURLOPT_PROTOCOLS => CURLPROTO_SMTP | CURLPROTO_SMTPS,
        CURLOPT_MAIL_FROM => '<'.$from.'>',
        CURLOPT_MAIL_RCPT => ['<'.$to.'>'],
        CURLOPT_UPLOAD => true,
        CURLOPT_READFUNCTION => static function ($handle, $stream, int $length) use (&$position, $message): string {
            $chunk = substr($message, $position, $length);
            $position += strlen($chunk);
            return $chunk;
        },
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 90,
    ];
    if ($config['username'] !== '') {
        $options[CURLOPT_USERNAME] = $config['username'];
        $options[CURLOPT_PASSWORD] = $config['password'];
    }
    if (setting('CURL_CA_BUNDLE') !== '') {
        $options[CURLOPT_CAINFO] = setting('CURL_CA_BUNDLE');
    }
    curl_setopt_array($curl, $options);
    $result = curl_exec($curl);
    $response = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_errno($curl);
    curl_close($curl);
    if ($result === false || $response < 200 || $response >= 300) {
        $detail = "SMTP response $response, cURL error $error.";
        if ($position >= strlen($message) && in_array($error, [CURLE_OPERATION_TIMEDOUT, CURLE_SEND_ERROR, CURLE_RECV_ERROR, CURLE_GOT_NOTHING], true)) {
            throw new DeliveryUncertain($detail);
        }
        throw new RuntimeException($detail);
    }
}

function claimDelivery(bool $includeTest, ?int $orderId = null): ?object
{
    $eligibility = $orderId === null
        ? "delivery_status IN ('queued','retry') AND next_delivery_at <= UTC_TIMESTAMP()"
        : "id = ? AND delivery_status IN ('queued','retry','failed')";
    $parameters = $orderId === null ? [(int) $includeTest] : [$orderId, (int) $includeTest];
    $connection = db();
    $connection->beginTransaction();
    try {
        $order = row("SELECT * FROM sales_orders WHERE status IN ('captured','partially_refunded')
            AND $eligibility
            AND (mode = 'live' OR ? = 1)
            ORDER BY next_delivery_at, id LIMIT 1 FOR UPDATE SKIP LOCKED", $parameters);
        if ($order) {
            $order->delivery_attempts++;
            updateRow('sales_orders', (int) $order->id, [
                'delivery_status' => 'sending', 'delivery_attempts' => $order->delivery_attempts,
                'next_delivery_at' => null,
            ]);
            insertRow('sales_email_attempts', [
                'order_id' => $order->id, 'attempt' => $order->delivery_attempts, 'status' => 'sending',
            ]);
        }
        $connection->commit();
        return $order;
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}

function finishDelivery(object $order, string $status, ?string $detail, string $recipient): void
{
    $connection = db();
    $connection->beginTransaction();
    try {
        $latest = row('SELECT status, delivery_status FROM sales_orders WHERE id = ? FOR UPDATE', [$order->id]);
        if ($latest?->delivery_status !== 'sending') {
            $connection->commit();
            return;
        }
        $now = gmdate('Y-m-d H:i:s');
        $retry = $status === 'failed' && $order->delivery_attempts < 5 && $latest->status !== 'refunded';
        updateRow('sales_orders', (int) $order->id, [
            'delivery_status' => $retry ? 'retry' : $status,
            'delivery_at' => $status === 'sent' ? $now : null,
            'next_delivery_at' => $retry ? gmdate('Y-m-d H:i:s', time() + 60 * (2 ** ($order->delivery_attempts - 1))) : null,
        ]);
        sql('UPDATE sales_email_attempts SET status = ?, recipient = ?, detail = ?, finished_at = ?
            WHERE order_id = ? AND attempt = ?', [$status, $recipient ?: null, $detail, $now, $order->id, $order->delivery_attempts]);
        $connection->commit();
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}

function recoverStaleDeliveries(): void
{
    sql("UPDATE sales_orders o JOIN sales_email_attempts a ON a.order_id = o.id AND a.attempt = o.delivery_attempts
        SET o.delivery_status = 'uncertain', a.status = 'uncertain', a.finished_at = UTC_TIMESTAMP(),
        a.detail = 'The mail process stopped before reporting the outcome.'
        WHERE o.delivery_status = 'sending' AND a.created_at < UTC_TIMESTAMP() - INTERVAL 10 MINUTE");
}

function deliverPurchase(object $order, array $config): void
{
    $recipient = $order->mode === 'test' ? ($config['test_recipient'] ?? '') : $order->buyer_email;
    $status = 'sent';
    $detail = null;
    try {
        $latest = row('SELECT status FROM sales_orders WHERE id = ?', [$order->id]);
        if (!in_array($latest?->status, ['captured', 'partially_refunded'], true)) {
            finishDelivery($order, 'canceled', 'The payment was refunded before delivery.', $recipient);
            return;
        }
        $files = [];
        foreach (rows('SELECT pdf_file, pdf_filename FROM sales_items WHERE order_id = ? ORDER BY id', [$order->id]) as $item) {
            $path = purchasePdf($item->pdf_file);
            if ($path === null) {
                throw new RuntimeException('A purchased PDF is missing.');
            }
            $files[] = ['name' => $item->pdf_filename, 'path' => $path];
        }
        if ($files === []) {
            throw new RuntimeException('This order has no PDF attachments.');
        }
        $from = $config['from'];
        smtpSend($config, $from, $recipient, purchaseEmail($from, $recipient, $order->receipt, $files, $config));
    } catch (DeliveryUncertain $error) {
        $status = 'uncertain';
        $detail = $error->getMessage();
    } catch (Throwable $error) {
        $status = 'failed';
        $detail = $error instanceof RuntimeException ? $error->getMessage() : 'Unexpected delivery error.';
    }
    finishDelivery($order, $status, $detail, $recipient);
}
