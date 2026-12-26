<?php

require_once __DIR__ . '/config.php';

$url = 'https://api.cloudflare.com/client/v4/accounts/'
     . CF_ACCOUNT_ID . '/ai/v1/chat/completions';

$data = [
    'model' => AI_MODEL,
    'messages' => [
        [
            'role' => 'user',
            'content' => 'Чому утворюється туман?'
        ]
    ],
    'stream' => false,
    'max_tokens' => 500,
    'chat_template_kwargs' => [
        'enable_thinking' => false
    ]
];

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . AI_API_KEY,
        'Content-Type: application/json'
    ],
    CURLOPT_POSTFIELDS => json_encode($data)
]);

$response = curl_exec($ch);

echo 'HTTP status: ' . curl_getinfo($ch, CURLINFO_HTTP_CODE);
echo PHP_EOL;
echo 'cURL error code: ' . curl_errno($ch);
echo PHP_EOL;

curl_close($ch);

$result = json_decode($response ?: '', true);

echo 'API error code: ';
echo $result['errors'][0]['code']
    ?? $result['error']['code']
    ?? 'none';

echo PHP_EOL;
echo PHP_EOL;
echo 'Full JSON response:';
echo PHP_EOL;

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
);