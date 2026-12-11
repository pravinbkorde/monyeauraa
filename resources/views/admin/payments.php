<div class="admin-page-heading">
    <div><h1>Payments</h1><p>Review Razorpay orders and PDF email delivery.</p></div>
</div>
<section class="admin-panel">
    <form class="admin-filters" method="get" action="/admin/payments">
        <label>Mode <select name="mode">
            <?php foreach (['test', 'live'] as $choice): ?>
                <option value="<?= e($choice) ?>" <?= $salesMode === $choice ? 'selected' : '' ?>><?= e(ucfirst($choice)) ?></option>
            <?php endforeach; ?>
        </select></label>
        <label>Payment status <select name="status">
            <option value="">All statuses</option>
            <?php foreach ($statuses as $choice): ?>
                <option value="<?= e($choice) ?>" <?= $choice === $filter ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $choice))) ?></option>
            <?php endforeach; ?>
        </select></label>
        <button class="admin-primary">Filter</button>
    </form>
    <div class="admin-table"><table>
        <thead><tr><th>Order</th><th>Buyer</th><th>Buyer email</th><th>Mobile</th><th>Amount</th><th>Payment</th><th>PDF email</th><th>Created (IST)</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $entry): ?>
            <tr><td><a href="/admin/payments?mode=<?= e($salesMode) ?>&amp;order=<?= e($entry->id) ?>">#<?= e($entry->id) ?></a></td>
                <td><?= e($entry->buyer_name) ?></td><td><?= e($entry->buyer_email) ?></td><td><?= e($entry->buyer_phone ?: '—') ?></td><td><?= e(salesAmount($entry->amount_paise)) ?></td>
                <td><?= e(ucfirst(str_replace('_', ' ', $entry->status))) ?></td><td><?= e(ucfirst($entry->delivery_status)) ?></td><td><?= e(adminDateTime($entry->created_at)) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?><tr><td colspan="8">No orders match these filters.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?php $filters = '&amp;mode='.rawurlencode($salesMode).'&amp;status='.rawurlencode($filter); ?>
    <p><?= e($total) ?> orders
        <?php if ($current > 1): ?> · <a href="/admin/payments?page=<?= $current - 1 ?><?= $filters ?>">Previous</a><?php endif; ?>
        <?php if ($current * 25 < $total): ?> · <a href="/admin/payments?page=<?= $current + 1 ?><?= $filters ?>">Next</a><?php endif; ?>
    </p>
</section>
<?php if ($detail): ?>
<section class="admin-panel">
    <h2>Order #<?= e($detail->id) ?></h2>
    <p><?= e($detail->buyer_email) ?> · <?= e($detail->buyer_phone ?: 'No mobile number') ?> · <?= e($detail->receipt) ?></p>
    <p>Razorpay order <?= e($detail->gateway_order_id ?: 'pending') ?> · Refunded <?= e(salesAmount($detail->refunded_paise)) ?></p>
    <p>PDF email: <strong><?= e(ucfirst($detail->delivery_status)) ?></strong>
        <?php if ($detail->delivery_at): ?> · Sent <?= e(adminDateTime($detail->delivery_at)) ?><?php endif; ?>
    </p>
    <?php if (in_array($detail->status, ['captured', 'partially_refunded'], true)
        && in_array($detail->delivery_status, ['queued', 'retry', 'failed'], true)): ?>
        <form method="post" action="/admin/payments/<?= e($detail->id) ?>/send-pdf">
            <?= csrfField() ?>
            <button type="submit" class="admin-primary">Send PDF email</button>
        </form>
    <?php endif; ?>
    <h3>Books</h3>
    <ul><?php foreach ($items as $item): ?><li><?= e($item->title) ?> · <?= e(salesAmount($item->price_paise)) ?></li><?php endforeach; ?></ul>
    <h3>Payment activity</h3>
    <ul><?php foreach ($paymentEvents as $event): ?><li><?= e(adminDateTime($event->created_at)) ?> · <?= e($event->event_type) ?> · <?= e($event->status) ?> · <?= e($event->payment_id) ?></li><?php endforeach; ?></ul>
    <?php if (!$paymentEvents): ?><p>No payment updates received.</p><?php endif; ?>
    <h3>Email delivery attempts</h3>
    <ul><?php foreach ($deliveryEvents as $event): ?><li><?= e(adminDateTime($event->created_at)) ?> · <?= e($event->status) ?> · <?= e($event->recipient) ?> <?= e($event->detail) ?></li><?php endforeach; ?></ul>
    <?php if (!$deliveryEvents): ?><p>No delivery attempts recorded.</p><?php endif; ?>
</section>
<?php endif; ?>
