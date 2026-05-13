<?php

declare(strict_types=1);

$config = require __DIR__ . '/config.php';

date_default_timezone_set($config['timezone'] ?? 'Europe/Moscow');

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, 'Метод запроса не поддерживается.', 405);
}

try {
    ensureLogDirectory();

    if (!checkRateLimit($config)) {
        respond(false, 'Слишком много заявок. Попробуйте позже или позвоните по телефону.', 429);
    }

    $csrfToken = (string)($_POST['csrf_token'] ?? '');
    $csrfCookie = (string)($_COOKIE['lead_csrf_token'] ?? '');
    if (!isValidCsrf($csrfToken, $csrfCookie)) {
        respond(false, 'Не удалось подтвердить отправку формы. Обновите страницу и попробуйте снова.', 400);
    }

    $honeypot = trim((string)($_POST['company'] ?? ''));
    if ($honeypot !== '') {
        respond(true, 'Заявка отправлена. Мы свяжемся с вами.');
    }

    $lead = collectLead();
    $errors = validateLead($lead);
    if ($errors !== []) {
        respond(false, reset($errors), 422);
    }

    saveLeadToCsv($lead, $config['leads_csv_path']);
    sendEmail($lead, $config);
    sendTelegram($lead, $config);
    sendAmoCrmWebhook($lead, $config);

    respond(true, 'Заявка отправлена. Мы свяжемся с вами и подскажем ориентир по цене.');
} catch (Throwable $exception) {
    logError($config, $exception->getMessage());
    respond(false, 'Заявка не отправилась. Пожалуйста, позвоните по телефону.', 500);
}

function collectLead(): array
{
    return [
        'created_at' => date('Y-m-d H:i:s'),
        'name' => cleanText((string)($_POST['name'] ?? ''), 80),
        'phone' => cleanPhone((string)($_POST['phone'] ?? '')),
        'service' => cleanText((string)($_POST['service'] ?? ''), 120),
        'wheel_size' => cleanText((string)($_POST['wheel_size'] ?? ''), 40),
        'comment' => cleanText((string)($_POST['comment'] ?? ''), 600),
        'contact_method' => cleanText((string)($_POST['contact_method'] ?? ''), 40),
        'page' => cleanUrl((string)($_POST['page'] ?? '')),
        'utm_source' => cleanText((string)($_POST['utm_source'] ?? ''), 180),
        'utm_medium' => cleanText((string)($_POST['utm_medium'] ?? ''), 180),
        'utm_campaign' => cleanText((string)($_POST['utm_campaign'] ?? ''), 180),
        'utm_content' => cleanText((string)($_POST['utm_content'] ?? ''), 180),
        'utm_term' => cleanText((string)($_POST['utm_term'] ?? ''), 180),
        'ip' => getClientIp(),
        'user_agent' => cleanText((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 255),
        'personal_data_consent' => isset($_POST['personal_data_consent']) ? 'true' : 'false',
        'privacy_policy_confirm' => isset($_POST['privacy_policy_confirm']) ? 'true' : 'false',
    ];
}

function validateLead(array $lead): array
{
    $errors = [];

    if (textLength($lead['name']) < 2) {
        $errors[] = 'Укажите имя.';
    }

    if (!preg_match('/^\+7\d{10}$/', $lead['phone'])) {
        $errors[] = 'Укажите телефон в формате +7 (999) 123-45-67.';
    }

    if (textLength($lead['service']) < 2) {
        $errors[] = 'Выберите услугу.';
    }

    if (textLength($lead['comment']) < 2) {
        $errors[] = 'Коротко опишите задачу или укажите диаметр колес.';
    }

    if ($lead['personal_data_consent'] !== 'true') {
        $errors[] = 'Нужно согласие на обработку персональных данных.';
    }

    if ($lead['privacy_policy_confirm'] !== 'true') {
        $errors[] = 'Нужно подтвердить ознакомление с политикой обработки персональных данных.';
    }

    return $errors;
}

function saveLeadToCsv(array $lead, string $path): void
{
    $isNew = !file_exists($path) || filesize($path) === 0;
    $handle = fopen($path, 'ab');

    if ($handle === false) {
        throw new RuntimeException('Cannot open leads CSV.');
    }

    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        throw new RuntimeException('Cannot lock leads CSV.');
    }

    if ($isNew) {
        fputcsv($handle, array_keys($lead), ';');
    }

    fputcsv($handle, array_values($lead), ';');
    flock($handle, LOCK_UN);
    fclose($handle);
}

function sendEmail(array $lead, array $config): void
{
    $to = trim((string)($config['lead_email_to'] ?? ''));
    if ($to === '' || $to === 'lead@example.com') {
        return;
    }

    $subject = encodeSubject((string)($config['lead_email_subject'] ?? 'Новая заявка'));
    $message = buildLeadMessage($lead);
    $from = trim((string)($config['lead_email_from'] ?? 'no-reply@example.com'));
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . $from,
        'Reply-To: ' . $from,
    ];

    if (!mail($to, $subject, $message, implode("\r\n", $headers))) {
        throw new RuntimeException('Mail function returned false.');
    }
}

function sendTelegram(array $lead, array $config): void
{
    if (empty($config['telegram_enabled'])) {
        return;
    }

    $token = trim((string)($config['telegram_bot_token'] ?? ''));
    $chatId = trim((string)($config['telegram_chat_id'] ?? ''));
    if ($token === '' || $chatId === '') {
        return;
    }

    $url = 'https://api.telegram.org/bot' . $token . '/sendMessage';
    $payload = http_build_query([
        'chat_id' => $chatId,
        'text' => buildLeadMessage($lead),
        'disable_web_page_preview' => 'true',
    ]);

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $payload,
            'timeout' => 6,
        ],
    ]);

    $result = @file_get_contents($url, false, $context);
    if ($result === false) {
        throw new RuntimeException('Telegram request failed.');
    }
}

function sendAmoCrmWebhook(array $lead, array $config): void
{
    if (empty($config['amocrm_webhook_enabled'])) {
        return;
    }

    $url = trim((string)($config['amocrm_webhook_url'] ?? ''));
    if ($url === '') {
        return;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json; charset=utf-8\r\n",
            'content' => json_encode($lead, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'timeout' => 6,
        ],
    ]);

    $result = @file_get_contents($url, false, $context);
    if ($result === false) {
        throw new RuntimeException('AmoCRM webhook request failed.');
    }
}

function buildLeadMessage(array $lead): string
{
    $lines = [
        'Новая заявка с сайта шиномонтажа',
        'Дата: ' . $lead['created_at'],
        'Имя: ' . $lead['name'],
        'Телефон: ' . $lead['phone'],
        'Услуга: ' . $lead['service'],
        'Диаметр: ' . ($lead['wheel_size'] ?: 'не указан'),
        'Комментарий: ' . $lead['comment'],
        'Способ связи: ' . ($lead['contact_method'] ?: 'не указан'),
        'Страница: ' . $lead['page'],
        'UTM source: ' . $lead['utm_source'],
        'UTM medium: ' . $lead['utm_medium'],
        'UTM campaign: ' . $lead['utm_campaign'],
        'UTM content: ' . $lead['utm_content'],
        'UTM term: ' . $lead['utm_term'],
        'IP: ' . $lead['ip'],
        'User Agent: ' . $lead['user_agent'],
        'Согласие ПДн: ' . $lead['personal_data_consent'],
        'Политика ПДн: ' . $lead['privacy_policy_confirm'],
    ];

    return implode("\n", $lines);
}

function checkRateLimit(array $config): bool
{
    $path = (string)($config['rate_limit_path'] ?? (__DIR__ . '/logs/rate-limit.json'));
    $window = (int)($config['rate_limit_window_seconds'] ?? 900);
    $max = (int)($config['rate_limit_max_requests'] ?? 5);
    $ip = getClientIp();
    $now = time();
    $data = [];

    if (file_exists($path)) {
        $decoded = json_decode((string)file_get_contents($path), true);
        if (is_array($decoded)) {
            $data = $decoded;
        }
    }

    foreach ($data as $storedIp => $timestamps) {
        $data[$storedIp] = array_values(array_filter((array)$timestamps, static function ($timestamp) use ($now, $window) {
            return (int)$timestamp > ($now - $window);
        }));
        if ($data[$storedIp] === []) {
            unset($data[$storedIp]);
        }
    }

    $data[$ip] = $data[$ip] ?? [];
    if (count($data[$ip]) >= $max) {
        file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        return false;
    }

    $data[$ip][] = $now;
    file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    return true;
}

function isValidCsrf(string $token, string $cookie): bool
{
    return $token !== ''
        && $cookie !== ''
        && preg_match('/^[a-f0-9]{48,128}$/', $token) === 1
        && hash_equals($cookie, $token);
}

function cleanText(string $value, int $maxLength): string
{
    $value = trim(strip_tags($value));
    $value = preg_replace('/\s+/u', ' ', $value) ?? '';
    return textSlice($value, $maxLength);
}

function cleanUrl(string $value): string
{
    $value = trim(strip_tags($value));
    if (textLength($value) > 500) {
        $value = textSlice($value, 500);
    }
    return $value;
}

function textLength(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value);
    }

    return strlen($value);
}

function textSlice(string $value, int $maxLength): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength);
    }

    return substr($value, 0, $maxLength);
}

function cleanPhone(string $value): string
{
    $digits = preg_replace('/\D+/', '', $value) ?? '';
    if (str_starts_with($digits, '8')) {
        $digits = '7' . substr($digits, 1);
    }
    if (!str_starts_with($digits, '7')) {
        $digits = '7' . $digits;
    }
    return '+'. substr($digits, 0, 11);
}

function getClientIp(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function ensureLogDirectory(): void
{
    $dir = __DIR__ . '/logs';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create logs directory.');
    }
}

function logError(array $config, string $message): void
{
    $path = (string)($config['error_log_path'] ?? (__DIR__ . '/logs/error.log'));
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
}

function encodeSubject(string $subject): string
{
    return '=?UTF-8?B?' . base64_encode($subject) . '?=';
}

function respond(bool $success, string $message, int $status = 200): void
{
    http_response_code($status);
    echo json_encode([
        'success' => $success,
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
