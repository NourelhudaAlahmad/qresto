<?php

// Messages the server returns to people: validation errors, toasts and
// lockouts. Keep en and ar key-for-key; tests/Feature/ServerMessagesTest.php checks.

return [
    'cart' => [
        'empty' => 'Your cart is empty.',
        'item_invalid' => 'The selected menu item is invalid.',
        'item_unavailable' => 'This item is currently unavailable.',
        'variant_required' => 'Please select a variant.',
        'variant_invalid' => 'The selected variant is invalid.',
        'addons_invalid' => 'One or more selected add-ons are invalid.',
        'addons_unavailable' => 'One or more selected add-ons are unavailable.',
        'qty_max' => 'The total quantity may not be greater than 99.',
    ],

    'checkout' => [
        'tip_currency' => 'The tip currency does not match the cart currency.',
        'split_ways' => 'Split ways must be between 1 and 8.',
        'existing_order_no_payment' => 'The existing order does not have a payment.',
        'idempotency_key' => 'The idempotency key may not be greater than 100 characters.',
        'challenge_invalid' => 'This payment challenge is no longer valid.',
        'auth_not_completed' => 'The card authentication was not completed.',
        'auth_required' => 'Card authentication is still required.',
        'previous_payment_pending' => 'We could not confirm your last card payment yet. Try again in a moment.',
        'item_unavailable' => ':dish is no longer available. Remove it from your cart to continue.',
    ],

    'promo' => [
        'code_taken' => 'There is already a code with that name.',
        'code_locked' => 'Guests have used this code, so its name cannot change.',
        'code_format' => 'Use 3 to 30 letters A–Z, numbers or dashes.',
        'percent_max' => 'A percentage cannot be more than 100.',
        'value_format' => 'Enter an amount above zero, like 10 or 7.50.',
        'ends_after_starts' => 'The end must be after the start.',
        'max_uses_min' => 'The limit cannot be lower than the uses so far.',
        'used_not_deleted' => 'Guests have used this code. End it instead, so its history stays.',
        'invalid' => 'This promo code is invalid.',
        'not_active' => 'This promo code is not active yet.',
        'expired' => 'This promo code has expired.',
        'limit_reached' => 'This promo code has reached its usage limit.',
    ],

    'refund' => [
        'changed' => 'This payment was refunded a moment ago. Check the new balance and try again.',
        'bill_open' => 'Close this bill first, or void the order.',
        'reason' => 'Say why, in 3 to 200 characters.',
        'failed' => 'The refund could not be completed. Nothing was sent back.',
        'not_allowed' => 'You are not allowed to refund payments.',
        'only_paid' => 'Only paid payments can be refunded.',
        'currency' => 'The refund currency does not match the payment currency.',
        'positive' => 'The refund amount must be greater than zero.',
        'exceeds' => 'The refund amount exceeds the remaining payment amount.',
    ],

    'payment' => [
        'staff_required' => 'A staff member is required to settle this payment.',
        'no_intent' => 'This payment does not have a gateway intent.',
        'positive' => 'Payment amount must be greater than zero.',
        'already_paid_full' => 'This order has already been fully paid.',
        'exceeds_balance' => 'Payment amount exceeds the remaining balance.',
        'exceeds_total' => 'Payments exceed the order total.',
    ],

    'floor' => [
        'not_yours' => 'This table is not yours tonight.',
        'only_free_seated' => 'Only free tables can be seated.',
        'party_too_big' => 'Party size cannot exceed the table capacity.',
        'seat_unpaid' => 'Cannot seat a table with an unpaid order.',
        'free_unpaid' => 'Cannot free this table while an unpaid bill exists.',
        'order_not_found' => 'Order not found for this table.',
        'already_paid' => 'This order has already been paid.',
        'serve_first' => 'The order must be served before payment.',
        'exceeds_balance' => 'Payment exceeds the remaining balance.',
        'method_mismatch' => 'Payment method does not match the order.',
        'pending_as_recorded' => 'An existing pending payment must be settled as recorded.',
        'payment_failed' => 'Payment could not be completed.',
    ],

    'orders' => [
        'cannot_advance' => 'This order cannot be advanced.',
        'awaiting_card_authentication' => 'The guest has not finished paying for this order yet.',
        'cannot_void' => 'This order cannot be voided.',
        'reassign_waiter' => 'Select an active waiter from this restaurant.',
        'reassign_active_only' => 'Only active orders can be reassigned.',
    ],

    'menu' => [
        'category_not_empty' => 'Move or delete its dishes first.',
        'photo_dimensions' => 'Use a 4:3 photo at least 1200px wide.',
        'photo_type' => 'Use a JPEG, PNG or WebP photo.',
        'price_format' => 'Enter a price like 18 or 18.50.',
        'dish_on_open_order' => ':dish is on an open order. Delete it once those orders are paid.',
    ],

    'reports' => [
        'range_max' => 'Pick a range of at most a year.',
        'end_after_start' => 'The end date must be on or after the start date.',
    ],

    'auth' => [
        'shift_qr_invalid' => 'Invalid or expired shift QR.',
        'shift_qr_used' => 'Invalid, expired, or already used shift QR.',
        'account_unavailable' => 'This account is unavailable.',
        'invitation_expired' => 'This link has expired or was already used. Ask your manager for a new one.',
        'password_set' => 'Your password is set. Sign in to start your shift.',
        'locked_after_attempts' => 'Account locked for 10 minutes after 3 failed sign-in attempts.',
        'shift_qr_not_authorized' => 'Not authorized to issue a shift QR for this staff member.',
        'locked_for' => 'Account locked. Try again in :minutes minute(s).',
    ],

    'tables' => [
        'number_taken' => 'There is already a table with that number.',
        'number_format' => 'Use letters, numbers, spaces or dashes.',
        'has_guests' => 'Table :table has guests right now. Free it first.',
        'unpaid_bill' => 'Table :table still has an unpaid bill.',
        'number_retired' => 'A retired table uses that number. Add it again from "New table" to bring it back.',
    ],

    'restaurant' => [
        'currency' => 'Pick a currency from the list.',
        'timezone' => 'Pick a timezone from the list.',
        'locale_unavailable' => 'That language is not available yet.',
        'default_locale' => 'The default language must be one of the languages you offer.',
        'service_charge_max' => 'A service charge above 30% is almost certainly a typo.',
        'closes_after_opens' => 'Closing time must be after opening time.',
    ],

    'staff' => [
        'open_orders' => '{1} :name still has :count open order. Reassign it first.|[2,*] :name still has :count open orders. Reassign them first.',
        'reactivate_first' => 'Reactivate this account first.',
        'own_account' => 'You cannot change your own account here.',
        'owner_managed' => 'Manager and admin accounts are managed by the owner.',
        'name_required' => 'Enter the full name.',
        'email_required' => 'Enter a work email.',
        'email_format' => 'Enter a work email, like name@albustan.co.',
        'email_taken' => 'Someone already uses this email.',
        'role_allowed' => 'You can add waiters, runners, cashiers and kitchen staff only.',
        'table_not_on_floor' => 'One of those tables is not on this floor.',
    ],

    'locale' => [
        'unsupported' => 'The selected locale is not supported by this restaurant.',
    ],

    'settings' => [
        'profile_updated' => 'Profile updated.',
        'password_updated' => 'Password updated.',
    ],

    'permissions' => [
        'admin_keeps_config' => 'The admin role always keeps system config, so nobody is locked out.',
        'own_role' => 'You cannot remove a capability from your own role.',
    ],

    'card' => [
        'declined' => 'Your card was declined.',
        'insufficient_funds' => 'Your card has insufficient funds.',
        'incorrect_number' => 'Your card number is incorrect.',
        'expired' => 'Your card has expired.',
        'incorrect_cvc' => 'Your card’s security code is incorrect.',
        'processing_error' => 'Your card could not be processed. Try again.',
        'authentication_failed' => 'Your bank could not verify this payment. Try again or use another card.',
        'cancelled' => 'This payment was cancelled. Try again.',
        'unavailable' => 'We could not reach the card network. Try again in a moment.',
    ],

    'service_requests' => [
        'already_open' => 'This request is already open.',
    ],

    'kitchen' => [
        'not_ready' => ':code is not ready to collect.',
        'gone' => ':code is no longer on the pass.',
    ],
];
