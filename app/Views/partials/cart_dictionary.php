<?php
$cartLanguageKeys = [
    'currency_egp', 'cart_added', 'cart_discount_saved', 'cart_quote_pending', 'promo_enter_code',
    'promo_connection_error', 'checkout_unavailable', 'cart_empty_alert', 'processing_btn', 'free_text',
];
?>
<script>window.STORE_CART_LABELS = <?= json_encode(array_combine($cartLanguageKeys, array_map('lang', $cartLanguageKeys)), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;</script>
