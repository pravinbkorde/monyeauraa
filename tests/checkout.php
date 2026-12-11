<?php

declare(strict_types=1);

require __DIR__.'/../app/runtime.php';
require __DIR__.'/../app/payments.php';
require __DIR__.'/../app/purchase-mail.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$signed = hash_hmac('sha256', 'order_123|pay_ABC', 'test-secret');
check(paymentSignatureMatches('order_123|pay_ABC', $signed, 'test-secret'), 'Valid signature rejected.');
check(!paymentSignatureMatches('order_123|pay_ABC ', $signed, 'test-secret'), 'Changed payload accepted.');
check(!paymentSignatureMatches('order_123|pay_ABC', $signed, ''), 'Missing secret accepted.');

$payment = ['id' => 'pay_ABC', 'order_id' => 'order_123', 'amount' => 12500, 'currency' => 'INR', 'status' => 'captured'];
$order = (object) ['gateway_order_id' => 'order_123', 'amount_paise' => 12500, 'currency' => 'INR'];
check(paymentMatchesOrder($payment, $order), 'Valid payment rejected.');
check(!paymentMatchesOrder(array_replace($payment, ['amount' => 1]), $order), 'Wrong amount accepted.');
check(!paymentMatchesOrder(array_replace($payment, ['currency' => 'USD']), $order), 'Wrong currency accepted.');
check(!paymentMatchesOrder(array_replace($payment, ['order_id' => 'order_other']), $order), 'Wrong order accepted.');

check(paymentAttemptState('captured', 'failed') === 'captured', 'Old failure reversed capture.');
check(paymentAttemptState('failed', 'captured') === 'captured', 'Late capture was ignored.');
check(paymentAttemptState('refunded', 'captured') === 'refunded', 'Old capture reversed refund.');

$pdf = tempnam(sys_get_temp_dir(), 'store_pdf_');
try {
    file_put_contents($pdf, "%PDF-1.4\nexample");
    $message = purchaseEmail('sales@example.com', 'buyer@example.com', 'Reference 101',
        [['name' => 'My book.pdf', 'path' => $pdf]], ['subject' => 'Your ebook is ready', 'body' => "Enjoy your new book!\nThank you."]);
    check(str_contains($message, 'To: <buyer@example.com>'), 'Wrong recipient.');
    check(str_contains($message, 'Subject: Your ebook is ready'), 'Custom subject missing.');
    check(str_contains($message, "Enjoy your new book!\r\nThank you.\r\n\r\nOrder reference: Reference 101"), 'Custom message or reference missing.');
    check(str_contains($message, 'Content-Type: application/pdf'), 'PDF MIME part missing.');
    check(str_contains($message, base64_encode(file_get_contents($pdf))), 'Attachment data missing.');
    check(str_contains($message, base64_encode(file_get_contents($pdf))), 'PDF attachment missing.');
} finally {
    unlink($pdf);
}

echo "Checkout signature, payment matching, state transitions and PDF attachment checks passed.\n";
