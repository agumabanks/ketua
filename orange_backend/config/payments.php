<?php

return [
    // Explicit, server-managed permission for changing collection routes.
    'admin_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('PAYMENT_ADMIN_IDS', ''))))),
    'obpay' => [
        'key' => env('OBPAY_API_KEY'),
        'merchant_id' => env('OBPAY_MERCHANT_ID'),
        'webhook_secret' => env('OBPAY_WEBHOOK_SECRET'),
        'approved' => (bool) env('OBPAY_ROLLOUT_APPROVED', false),
        'callback_url' => env('OBPAY_CALLBACK_URL', 'https://ketua.sanaa.co/api/payments/obpay/webhook'),
    ],
    'fees' => ['obpay_provider_bps' => 450, 'sanaa_share_bps' => 225, 'obpay_service_bps' => 675],
];
