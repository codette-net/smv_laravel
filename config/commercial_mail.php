<?php

return [
    'queue' => env('COMMERCIAL_MAIL_QUEUE', 'commercial-mail'),
    'max_attempts' => (int) env('COMMERCIAL_MAIL_MAX_ATTEMPTS', 3),
    'retry_delay_seconds' => (int) env('COMMERCIAL_MAIL_RETRY_DELAY_SECONDS', 300),
    'processing_timeout_minutes' => (int) env('COMMERCIAL_MAIL_PROCESSING_TIMEOUT_MINUTES', 15),
    'manual_orders' => [
        'operations_email' => env('SMV_MANUAL_ORDER_OPERATIONS_EMAIL'),
        'safe_recipient' => env('SMV_MANUAL_ORDER_SAFE_RECIPIENT'),
    ],
    'operations_bcc' => [
        'enabled' => filter_var(env('SMV_OPERATIONS_BCC_ENABLED', false), FILTER_VALIDATE_BOOL),
        'email' => env('SMV_OPERATIONS_EMAIL'),
    ],
];
