<?php

define('AI_PROVIDER', 'mock');
define('AI_API_KEY', '');
define('AI_MODEL', '');
define('CF_ACCOUNT_ID', '');

$requestJsonCalls = 0;

function requestJson($url, $data = null, $headers = [], $timeout = 10)
{
    global $requestJsonCalls;

    $requestJsonCalls++;
    throw new RuntimeException('Мережеві запити вимкнено в локальному тесті');
}

require_once __DIR__ . '/../ai.php';

function checkTest($condition, $message)
{
    if (! $condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$weatherContext = [
    'description'      => 'легкий дощ',
    'condition'        => 'Rain',
    'temperature_c'    => 12.5,
    'feels_like_c'     => 10.2,
    'humidity_percent' => 81,
    'wind_speed_ms'    => 4.3,
    'coord'            => ['lat' => 50.45, 'lon' => 30.52],
    'chat_id'          => 123456789,
];

$answer = askAI('Що вдягти на прогулянку?', $weatherContext);

checkTest(is_string($answer) && trim($answer) !== '', 'mock має повернути непорожній текст');
checkTest(
    stripos($answer, 'mock') !== false || stripos($answer, 'тестова') !== false,
    'mock-відповідь має бути явно позначена як тестова'
);
checkTest($requestJsonCalls === 0, 'mock не повинен виконувати мережеві запити');

$userContent = aiBuildUserContent(
    str_repeat('а', 600),
    $weatherContext
);
$decoded = json_decode($userContent, true);

checkTest(is_array($decoded), 'user-повідомлення має бути валідним JSON');
checkTest(mb_strlen($decoded['question'], 'UTF-8') === 500, 'запитання обмежене 500 символами');
checkTest($decoded['weather']['temperature_c'] === 12.5, 'погодні значення передаються в контексті');
checkTest(! isset($decoded['weather']['coord']), 'координати не передаються ШІ');
checkTest(! isset($decoded['weather']['chat_id']), 'chat_id не передається ШІ');
checkTest(strpos($userContent, '50.45') === false, 'сирі координати відсутні в user-повідомленні');

echo "OK: AI mock test passed\n";
