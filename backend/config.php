<?php

return [
    'site_name' => 'Шиномонтаж',
    'site_url' => '[АДРЕС САЙТА]',
    'timezone' => 'Europe/Moscow',

    'lead_email_to' => 'lead@example.com',
    'lead_email_from' => 'no-reply@example.com',
    'lead_email_subject' => 'Новая заявка с сайта шиномонтажа',

    'telegram_enabled' => false,
    'telegram_bot_token' => '',
    'telegram_chat_id' => '',

    'amocrm_webhook_enabled' => false,
    'amocrm_webhook_url' => '',

    'rate_limit_window_seconds' => 900,
    'rate_limit_max_requests' => 5,

    'leads_csv_path' => __DIR__ . '/leads.csv',
    'rate_limit_path' => __DIR__ . '/logs/rate-limit.json',
    'error_log_path' => __DIR__ . '/logs/error.log',
];
