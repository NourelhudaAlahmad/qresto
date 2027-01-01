<?php

// The printed receipt and the emailed one.
// Keep en and ar key-for-key; ServerCopyTest checks.

return [
    'title' => 'Order receipt',
    'head' => 'Receipt :code',
    'subject' => ':restaurant · receipt for order :code',
    'restaurant' => 'Restaurant',
    'paid_in_full' => 'Paid in full',
    'payment_pending' => 'Payment pending',
    'order' => 'Order number',
    'table' => 'Table',
    'date' => 'Date',
    'items' => 'Order details',
    'no_items' => 'No items available.',
    'item' => 'Item',
    'qty' => 'Qty',
    'amount' => 'Amount',
    'subtotal' => 'Subtotal',
    'service' => 'Service charge (:pct%)',
    'tip' => 'Tip',
    'discount' => 'Discount',
    'total' => 'Order total',
    'pos' => 'Card at table',
    'payments' => 'Payment summary',
    'no_payments' => 'No payments received yet.',
    'paid' => 'Amount paid',
    'refunded' => 'Refunded',
    'payment_complete' => 'Payment complete',
    'balance' => 'Balance due',
    'thanks' => 'Thank you for visiting!',
    'powered_by' => 'Powered by QResto',
    'print' => 'Print receipt',
    'print_hint' => 'Use your browser\'s print dialog to print or save the receipt.',
];
