<?php

require_once __DIR__ . '/../functions.php'; 

// Приймаємо тільки POST-запити
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Webhook: POST only');
}

// Перевіряємо секрет webhook
$secret = $_SERVER[
    'HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'
] ?? '';

if (! hash_equals(WEBHOOK_SECRET, $secret)) {
    http_response_code(403);
    exit;
}

// Отримуємо та декодуємо JSON
$json   = file_get_contents('php://input'); 
$update = json_decode($json, true);

if (! is_array($update)) {
    http_response_code(400);
    exit;
}

$message = $update['message'] ?? null; 

// Працюємо тільки з повідомленнями в особистому чаті
if (! $message || 
    ($message['chat']['type'] ?? '') !== 'private') {
    exit('OK');
}

$chatId = $message['chat']['id']; 
$text   = $message['text'] ?? '';

try {
    $command = mb_strtolower(trim($text), 'UTF-8'); 
    $command = rtrim($command, "!? .");

    // Команда /id доступна в особистому чаті до перевірки списку дозволених чатів
    if ($command === '/id') {
        sendMessage($chatId, (string) $chatId);
        exit('OK');
    }

    // Для решти дій доступ лише для чатів зі списку ALLOWED_CHAT_IDS
    if (! isAllowedChat($chatId)) {
        exit('OK');
    }
    
    if (isset(
        $message['location']['latitude'], 
        $message['location']['longitude']
    )) {
        $lat = $message['location']['latitude']; 
        $lon = $message['location']['longitude']; 
        
        sendWeather(
            $chatId, 
            $lat, 
            $lon, 
            'За надісланою геолокацією'
        );
        
        exit('OK');
    }

    if (preg_match('/^\/ask(?:@\w+)?(?:\s+(.*))?$/isu', trim($text), $matches)) {
        handleAskRequest($chatId, $matches[1] ?? '');
        exit('OK');
    }

    if (preg_match('/^\/advice(?:@\w+)?(?:\s+(.*))?$/isu', trim($text), $matches)) {
        handleAdviceRequest($chatId, $matches[1] ?? '');
        exit('OK');
    }
    
    switch ($command) {
        case '/start':
        case '← головне меню':
        case 'головне меню':
            sendMessage(
                $chatId, 
                "Привіт! Я консультант Weekend Club.\n"
                    . "Обери дію в меню або просто напиши своє запитання "
                    . "про клуб чи погоду звичайним текстом.", 
                mainMenu()
            );
            break; 
        
        // case '🌤 погода':
        // case 'погода':
        // case 'яка погода':
        //     sendMessage(
        //         $chatId, 
        //         'Обери місто.', 
        //         weatherMenu()
        //     );
        //     break;
        case '🌤 погода':
        case 'погода':
        case 'яка погода':
            

            sendMessage(
                $chatId, 
                "Обери місто або надішли геолокацію.\n"
                . "Приблизні координати передаються OpenWeather. "
                . "Надсилати власну геолокацію необов'язково.", 
                weatherMenu()
            );
            break;
        
        case '💬 як справи':
            sendMessage(
                $chatId, 
                getAnswer('як справи'), 
                mainMenu()
            );
            break;
        
        case '🤖 хто ти':
            sendMessage(
                $chatId, 
                getAnswer('хто ти'), 
                mainMenu()
            );
            break;
        
        case '/help':
        case 'ℹ️ допомога':
        case 'допомога':
            sendMessage(
                $chatId, 
                getBotHelpText(), 
                mainMenu()
            );
            break;

        case '✨ запитати ші':
        case 'запитати ші':
            handleAskRequest($chatId, '');
            break;

        case '💬 консультант клубу':
        case 'консультант клубу':
            handleConsultantRequest($chatId);
            break;

        case '💡 ші-порада':
        case 'ші-порада':
            handleAdviceRequest($chatId, '');
            break;
        
        // case 'київ':
        // case 'харків':
        // case 'львів':
        // case 'одеса':
        //     sendMessage(
        //         $chatId,
        //         'Обрано місто: ' . mb_convert_case(
        //             $command, MB_CASE_TITLE, 'UTF-8'
        //         ) . ".\nАктуальну погоду додамо в наступній роботі.",
        //         weatherMenu()
        //     );
        //     break;
        
        case 'київ':
        case 'харків':
        case 'львів':
        case 'одеса':
            $cities = getCities();
            $city = $cities[$command]; 
            
            sendWeather(
                $chatId, 
                $city[1], 
                $city[2], 
                $city[0]
            );
            break;
        
        
        default: 
            $plainText = trim((string) $text);

            if ($plainText === '') {
                break;
            }

            if (str_starts_with($plainText, '/')) {
                sendMessage(
                    $chatId,
                    "Невідома команда.\n\n" . getBotHelpText(),
                    mainMenu()
                );
                break;
            }

            $knownAnswer = getKnownAnswer($text);

            if ($knownAnswer !== null) {
                sendMessage($chatId, $knownAnswer, mainMenu());
                break;
            }

            handleAskRequest($chatId, $plainText);
    }

} catch (Throwable $e) {
    error_log('Помилка обробки повідомлення'); 
    http_response_code(500);
    exit;
}

echo 'OK';