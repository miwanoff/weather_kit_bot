<?php

function aiConfigValue($name, $default = '')
{
    return defined($name) ? (string) constant($name) : $default;
}

function aiSystemPrompt()
{
    $promptFile = __DIR__ . '/AI_PROMPT.md';
    $prompt = @file_get_contents($promptFile);

    if (! is_string($prompt) || trim($prompt) === '') {
        throw new RuntimeException('Не вдалося завантажити системний промпт ШІ');
    }

    return trim($prompt);
}

function aiKnowledgeBasePath()
{
    return __DIR__ . DIRECTORY_SEPARATOR . 'KNOWLEDGE.md';
}

function aiReadKnowledgeBaseFile($path)
{
    if (! is_string($path) || $path === '' || ! is_file($path) || ! is_readable($path)) {
        return [
            'ok'      => false,
            'message' => 'Консультант тимчасово недоступний: не вдалося знайти базу знань. Спробуй пізніше.',
        ];
    }

    $content = @file_get_contents($path);

    if (! is_string($content) || trim($content) === '') {
        return [
            'ok'      => false,
            'message' => 'Консультант тимчасово недоступний: база знань порожня. Спробуй пізніше.',
        ];
    }

    $content = trim($content);

    if (mb_strlen($content, 'UTF-8') > 8000) {
        return [
            'ok'      => false,
            'message' => 'Консультант тимчасово недоступний: база знань перевищує допустимий розмір. Спробуй пізніше.',
        ];
    }

    return [
        'ok'      => true,
        'content' => $content,
    ];
}

function aiLoadKnowledgeBase()
{
    return aiReadKnowledgeBaseFile(aiKnowledgeBasePath());
}

function aiBuildSystemContent($systemPrompt, $knowledgeBase)
{
    $systemPrompt = trim((string) $systemPrompt);
    $knowledgeBase = trim((string) $knowledgeBase);

    if ($systemPrompt === '' || $knowledgeBase === '') {
        throw new RuntimeException('Не вдалося підготувати системний контекст ШІ');
    }

    return $systemPrompt
        . "\n\n---\n\nБаза знань Weekend Club (використовуй лише факти з неї):\n\n"
        . $knowledgeBase;
}

function aiBuildMessages($systemPrompt, $knowledgeBase, $question, $weatherContext = null)
{
    return [
        [
            'role'    => 'system',
            'content' => aiBuildSystemContent($systemPrompt, $knowledgeBase),
        ],
        [
            'role'    => 'user',
            'content' => aiBuildUserContent($question, $weatherContext),
        ],
    ];
}

function aiSanitizeWeatherContext($weatherContext)
{
    if (! is_array($weatherContext)) {
        return [];
    }

    $allowedText = [
        'description' => 200,
        'condition'   => 100,
    ];
    $allowedNumbers = [
        'temperature_c',
        'feels_like_c',
        'humidity_percent',
        'wind_speed_ms',
    ];
    $result = [];

    foreach ($allowedText as $key => $maxLength) {
        if (! array_key_exists($key, $weatherContext)) {
            continue;
        }

        $value = $weatherContext[$key];

        if (! is_string($value)) {
            continue;
        }

        $value = trim($value);

        if ($value === '') {
            continue;
        }

        if (mb_strlen($value, 'UTF-8') > $maxLength) {
            $value = mb_substr($value, 0, $maxLength, 'UTF-8');
        }

        $result[$key] = $value;
    }

    foreach ($allowedNumbers as $key) {
        if (! array_key_exists($key, $weatherContext)) {
            continue;
        }

        $value = $weatherContext[$key];

        if (is_int($value) || is_float($value)) {
            $result[$key] = $value;
        } elseif (is_string($value) && is_numeric($value)) {
            $result[$key] = $value + 0;
        }
    }

    return $result;
}

function aiBuildUserContent($question, $weatherContext = null)
{
    $question = trim((string) $question);

    if ($question === '') {
        throw new RuntimeException('Порожнє запитання');
    }

    if (mb_strlen($question, 'UTF-8') > 500) {
        $question = mb_substr($question, 0, 500, 'UTF-8');
    }

    $data = ['question' => $question];
    $weather = aiSanitizeWeatherContext($weatherContext);

    if ($weather !== []) {
        $data['weather'] = $weather;
    }

    $encoded = json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    if ($encoded === false) {
        throw new RuntimeException('Не вдалося підготувати запит до ШІ');
    }

    return $encoded;
}

function aiResolveProvider()
{
    $provider = strtolower(trim(aiConfigValue('AI_PROVIDER', 'mock')));

    if ($provider === '') {
        $provider = 'mock';
    }

    if ($provider === 'mock') {
        return [
            'provider' => 'mock',
            'endpoint' => '',
            'model'    => '',
            'api_key'  => '',
        ];
    }

    $apiKey = trim(aiConfigValue('AI_API_KEY'));
    $model  = trim(aiConfigValue('AI_MODEL'));

    if ($apiKey === '') {
        throw new RuntimeException('Не налаштовано ключ ШІ');
    }

    switch ($provider) {
        case 'cloudflare':
            $accountId = trim(aiConfigValue('CF_ACCOUNT_ID'));

            if (! preg_match('/^[a-f0-9]{32}$/i', $accountId)) {
                throw new RuntimeException('Некоректний формат CF_ACCOUNT_ID');
            }

            if ($model === '') {
                throw new RuntimeException('Не вказано модель ШІ');
            }

            return [
                'provider' => 'cloudflare',
                'endpoint' => 'https://api.cloudflare.com/client/v4/accounts/'
                    . $accountId . '/ai/v1/chat/completions',
                'model'    => $model,
                'api_key'  => $apiKey,
            ];

        case 'openrouter':
            if ($model === '') {
                $model = 'openrouter/free';
            }

            if ($model !== 'openrouter/free') {
                throw new RuntimeException('Дозволено лише модель openrouter/free');
            }

            return [
                'provider' => 'openrouter',
                'endpoint' => 'https://openrouter.ai/api/v1/chat/completions',
                'model'    => $model,
                'api_key'  => $apiKey,
            ];

        case 'gemini':
            if ($model === '') {
                throw new RuntimeException('Не вказано модель ШІ');
            }

            return [
                'provider' => 'gemini',
                'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions',
                'model'    => $model,
                'api_key'  => $apiKey,
            ];

        default:
            throw new RuntimeException('Невідомий провайдер ШІ');
    }
}

function askAI($question, $weatherContext = null)
{
    $question = trim((string) $question);

    if ($question === '') {
        throw new RuntimeException('Порожнє запитання');
    }

    $systemPrompt  = aiSystemPrompt();
    $knowledgeBase = aiLoadKnowledgeBase();

    if (empty($knowledgeBase['ok'])) {
        return (string) ($knowledgeBase['message']
            ?? 'Консультант тимчасово недоступний. Спробуй пізніше.');
    }

    $messages = aiBuildMessages(
        $systemPrompt,
        $knowledgeBase['content'],
        $question,
        $weatherContext
    );

    $provider = strtolower(trim(aiConfigValue('AI_PROVIDER', 'mock')));

    if ($provider === '' || $provider === 'mock') {
        return '🧪 Тестова відповідь ШІ (mock): реальний запит не виконувався.';
    }

    $config = aiResolveProvider();

    $payload = [
        'model' => $config['model'],
        'messages' => $messages,
        'stream'     => false,
        'max_tokens' => 500,
    ];
    
    if (
    AI_PROVIDER === 'cloudflare' &&
    AI_MODEL === '@cf/google/gemma-4-26b-a4b-it'
) {
    $payload['chat_template_kwargs'] = [
        'enable_thinking' => false
    ];
}

    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $config['api_key'],
    ];

    try {
        $response = requestJson($config['endpoint'], $payload, $headers, 8);
    } catch (RuntimeException $e) {
        $status = (int) $e->getCode();

        if ($status === 401 || $status === 403) {
            throw new RuntimeException('Помилка автентифікації ШІ-сервісу', $status);
        }

        if ($status === 429) {
            throw new RuntimeException('ШІ-сервіс тимчасово обмежив запити', $status);
        }

        if ($status === 408) {
            throw new RuntimeException('ШІ-сервіс не відповів вчасно', $status);
        }

        throw new RuntimeException('ШІ-сервіс тимчасово недоступний', $status);
    }

    $content = $response['choices'][0]['message']['content'] ?? null;

    if (! is_string($content) || trim($content) === '') {
        throw new RuntimeException('Порожня або некоректна відповідь ШІ');
    }

    $content = trim($content);

    if (mb_strlen($content, 'UTF-8') > 3000) {
        $content = mb_substr($content, 0, 3000, 'UTF-8');
    }

    return $content;
}