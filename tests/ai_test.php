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

// База знань читається з фіксованого локального шляху та містить реальні факти.
$knowledgePath = aiKnowledgeBasePath();
$realKnowledge = aiLoadKnowledgeBase();

checkTest(
    $knowledgePath === dirname(__DIR__) . DIRECTORY_SEPARATOR . 'KNOWLEDGE.md',
    'шлях до бази знань має бути фіксованим у корені проєкту'
);
checkTest(! empty($realKnowledge['ok']), 'реальна база знань має завантажуватися');
checkTest(
    isset($realKnowledge['content'])
        && strpos($realKnowledge['content'], '300 грн') !== false
        && strpos($realKnowledge['content'], '450 грн') !== false,
    'база знань має містити факти Weekend Club'
);

// Формування контексту з тестовими фактами без мережі.
$testPrompt = 'Тестова системна інструкція: відповідай лише за наданими фактами.';
$testKnowledge = "Тестовий факт 1: вартість тестової прогулянки — 123 грн.\n"
    . 'Тестовий факт 2: тривалість — 45 хвилин.';
$testMessages = aiBuildMessages(
    $testPrompt,
    $testKnowledge,
    'Скільки коштує тестова прогулянка?',
    $weatherContext
);

checkTest(count($testMessages) === 2, 'мають бути system- і user-повідомлення');
checkTest($testMessages[0]['role'] === 'system', 'перше повідомлення має бути системним');
checkTest($testMessages[1]['role'] === 'user', 'друге повідомлення має бути від користувача');
checkTest(
    strpos($testMessages[0]['content'], $testPrompt) !== false,
    'системне повідомлення містить системні інструкції'
);
checkTest(
    strpos($testMessages[0]['content'], '123 грн') !== false
        && strpos($testMessages[0]['content'], '45 хвилин') !== false,
    'системне повідомлення містить тестові факти бази знань'
);

$decoded = json_decode($testMessages[1]['content'], true);

checkTest(is_array($decoded), 'user-повідомлення має бути валідним JSON');
checkTest(
    ($decoded['question'] ?? '') === 'Скільки коштує тестова прогулянка?',
    'user-повідомлення містить поточне запитання'
);
checkTest(($decoded['weather']['temperature_c'] ?? null) === 12.5, 'погодні дані передаються в контексті');
checkTest(! isset($decoded['weather']['coord']), 'координати не передаються ШІ');
checkTest(! isset($decoded['weather']['chat_id']), 'chat_id не передається ШІ');
checkTest(
    strpos($testMessages[1]['content'], '50.45') === false,
    'сирі координати відсутні в user-повідомленні'
);

// Реальні інструкції та база знань також коректно об’єднуються в системний контекст.
$systemWithRealData = aiBuildSystemContent(
    aiSystemPrompt(),
    $realKnowledge['content']
);

checkTest(
    strpos($systemWithRealData, 'Weekend Club') !== false
        && strpos($systemWithRealData, '300 грн') !== false,
    'системний контекст містить інструкції та базу знань'
);

// Відсутній, порожній і завеликий файл бази знань дають зрозуміле повідомлення.
$tmpBase = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
    . DIRECTORY_SEPARATOR . 'weather_kit_ai_test_' . getmypid();
$missingPath = $tmpBase . '_missing.md';
$emptyPath   = $tmpBase . '_empty.md';
$tooLargePath = $tmpBase . '_too_large.md';
$limitPath   = $tmpBase . '_limit.md';
$tmpFiles    = [$emptyPath, $tooLargePath, $limitPath];

register_shutdown_function(function () use ($tmpFiles) {
    foreach ($tmpFiles as $file) {
        @unlink($file);
    }
});

checkTest(
    file_put_contents($emptyPath, "  \n") !== false,
    'не вдалося створити порожній тестовий файл'
);
checkTest(
    file_put_contents($tooLargePath, str_repeat('а', 8001)) !== false,
    'не вдалося створити завеликий тестовий файл'
);
checkTest(
    file_put_contents($limitPath, str_repeat('а', 8000)) !== false,
    'не вдалося створити файл на межі ліміту'
);

$missing = aiReadKnowledgeBaseFile($missingPath);
$empty   = aiReadKnowledgeBaseFile($emptyPath);
$tooLarge = aiReadKnowledgeBaseFile($tooLargePath);
$atLimit = aiReadKnowledgeBaseFile($limitPath);

checkTest(empty($missing['ok']) && trim($missing['message'] ?? '') !== '', 'відсутній файл має повертати повідомлення');
checkTest(empty($empty['ok']) && trim($empty['message'] ?? '') !== '', 'порожній файл має повертати повідомлення');
checkTest(empty($tooLarge['ok']) && trim($tooLarge['message'] ?? '') !== '', 'файл понад 8000 символів має повертати повідомлення');
checkTest(! empty($atLimit['ok']), 'файл рівно 8000 символів має прийматися');

// Mock-режим працює без мережевих запитів.
$answer = askAI('Що вдягти на прогулянку?', $weatherContext);

checkTest(is_string($answer) && trim($answer) !== '', 'mock має повернути непорожній текст');
checkTest(
    stripos($answer, 'mock') !== false || stripos($answer, 'тестова') !== false,
    'mock-відповідь має бути явно позначена як тестова'
);

$userContent = aiBuildUserContent(
    str_repeat('а', 600),
    $weatherContext
);
$decodedLong = json_decode($userContent, true);

checkTest(is_array($decodedLong), 'user-повідомлення з довгим запитанням має бути валідним JSON');
checkTest(mb_strlen($decodedLong['question'], 'UTF-8') === 500, 'запитання обмежене 500 символами');
checkTest($requestJsonCalls === 0, 'локальний тест не повинен виконувати мережеві запити');

echo "OK: AI mock test passed\n";
