<?php

$envFile = __DIR__ . '/.env';
$env = is_file($envFile)
    ? @parse_ini_file($envFile, false, INI_SCANNER_RAW)
    : false;

if ($env === false) {
    throw new RuntimeException('Не вдалося завантажити конфігурацію');
}

foreach (['BOT_TOKEN', 'WEBHOOK_SECRET', 'WEATHER_API_KEY'] as $name) {
    if (empty($env[$name])) {
        throw new RuntimeException('Відсутній обов’язковий параметр');
    }

    define($name, $env[$name]);
}

define('AI_PROVIDER', $env['AI_PROVIDER'] ?? 'mock');
define('AI_API_KEY', $env['AI_API_KEY'] ?? '');
define('AI_MODEL', $env['AI_MODEL'] ?? '');
define('CF_ACCOUNT_ID', $env['CF_ACCOUNT_ID'] ?? '');

$ids = explode(',', $env['ALLOWED_CHAT_IDS'] ?? '');
$ids = array_map('trim', $ids);

define('ALLOWED_CHAT_IDS', array_values(array_filter(
    $ids, fn($id) => $id !== ''
)));

unset($env, $envFile, $ids, $name);