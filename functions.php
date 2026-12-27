<?php

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/ai.php';

function requestJson($url, $data = null, $headers = [], $timeout = 10)
{
    $ch = curl_init($url);

    $timeout = is_numeric($timeout) && $timeout > 0
        ? (int) ceil((float) $timeout)
        : 10;
    $connectTimeout = min(5, $timeout);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => $connectTimeout,
        CURLOPT_TIMEOUT        => $timeout,
    ]);

    if (! is_array($headers)) {
        $headers = [];
    }

    if ($data !== null) {
        $hasContentType = false;

        foreach ($headers as $header) {
            if (is_string($header) &&
                stripos($header, 'Content-Type:') === 0) {
                $hasContentType = true;
                break;
            }
        }

        if (! $hasContentType) {
            $headers[] = 'Content-Type: application/json';
        }

        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt(
            $ch,
            CURLOPT_POSTFIELDS,
            json_encode($data, JSON_UNESCAPED_UNICODE)
        );
    }

    if ($headers !== []) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, array_values($headers));
    }

    $response = curl_exec($ch);
    $errno    = curl_errno($ch);
    $status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($response === false) {
        if ($errno === CURLE_OPERATION_TIMEDOUT) {
            throw new RuntimeException('Час очікування HTTP-запиту вичерпано', 408);
        }

        throw new RuntimeException('Помилка HTTP-запиту');
    }

    if ($status < 200 || $status >= 300) {
        throw new RuntimeException('Помилка HTTP-запиту', $status);
    }

    $result = json_decode($response, true);

    if (! is_array($result)) {
        throw new RuntimeException('Некоректна JSON-відповідь');
    }

    return $result;
}

function telegram($method, $data = []) 
{
    $url = 'https://api.telegram.org/bot'
        . BOT_TOKEN . '/' . $method; 
    
    $result = requestJson($url, $data);
    
    if (empty($result['ok'])) {
        throw new RuntimeException('Помилка Telegram Bot API');
    }
    
    return $result;
}

function sendMessage($chatId, $text, $keyboard = null) 
{
    $data = [
        'chat_id' => $chatId, 
        'text'    => $text, 
    ];
    
    if ($keyboard !== null) {
        $data['reply_markup'] = $keyboard;
    }
    
    return telegram('sendMessage', $data);
}

function getKnownAnswer($text)
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    $text = rtrim($text, "!? .");

    $answers = [
        'привіт'      => [
            'Привіт! 👋',
            'Вітаю! Радий тебе бачити!',
            'О, привіт! Як настрій?',
        ],
        'добрий день' => [
            'Вітаю!',
            'Гарного дня!',
        ],
        'як справи'   => [
            'Чудово! А в тебе?',
            'Все добре! Готовий до нових запитань.',
        ],
        'хто ти'      => [
            'Я консультант Weekend Club. Допомагаю з інформацією про клуб, послуги, правила участі та погоду.',
        ],
        'що ти вмієш' => [
            'Можу показати погоду в містах із меню, дати погодну пораду та відповісти на запитання про Weekend Club. Просто напиши запитання звичайним текстом.',
        ],
        'дякую'       => [
            'Будь ласка!',
            'Радий допомогти!',
            'Звертайся ще!',
        ],
        'бувай'       => [
            'До нових зустрічей!',
            'Гарного дня!',
        ],
    ];

    if (isset($answers[$text])) {
        $variants = $answers[$text];

        return $variants[array_rand($variants)];
    }

    return null;
}

function getAnswer($text)
{
    $answer = getKnownAnswer($text);

    return $answer !== null
        ? $answer
        : 'Вибач, я поки не знаю відповіді.';
}

function getBotHelpText()
{
    return "Я консультант Weekend Club.\n\n"
        . "• Напиши запитання звичайним текстом — відповім про послуги, ціни та правила участі.\n"
        . "• /ask ЗАПИТАННЯ — поставити запитання ШІ.\n"
        . "• /advice МІСТО — отримати погодну пораду.\n"
        . "• /id — показати ID цього чату.\n"
        . "• Кнопки меню допоможуть переглянути погоду.\n\n"
        . 'Я не бронюю місця й не приймаю оплату — запис здійснює адміністратор клубу.';
}

function isAllowedChat($chatId)
{
    $chatId = (string) $chatId;

    foreach (ALLOWED_CHAT_IDS as $allowedId) {
        if ((string) $allowedId === $chatId) {
            return true;
        }
    }

    return false;
}

function mainMenu() 
{
    return [
        'keyboard'        => [
            ['🌤 Погода', '💬 Як справи?'], 
            ['🤖 Хто ти?', 'ℹ️ Допомога'], 
            ['✨ Запитати ШІ', '💡 ШІ-порада'],
            ['💬 Консультант клубу'],
        ], 
        'resize_keyboard' => true, 
    ];
}

function getCities()
{
    return [
        'київ'   => ['Київ', 50.45, 30.52],
        'харків' => ['Харків', 49.99, 36.23],
        'львів'  => ['Львів', 49.84, 24.03],
        'одеса'  => ['Одеса', 46.48, 30.73],
    ];
}

function weatherMenu() 
{
    $cityRows = [];
    $currentRow = [];

    foreach (getCities() as $city) {
        $currentRow[] = $city[0];

        if (count($currentRow) === 2) {
            $cityRows[] = $currentRow;
            $currentRow = [];
        }
    }

    if ($currentRow !== []) {
        $cityRows[] = $currentRow;
    }

    $keyboard = $cityRows;
    $keyboard[] = [
        [
            'text'             => '📍 Моя геолокація', 
            'request_location' => true, 
        ],
    ];
    $keyboard[] = ['← Головне меню'];

    return [
        'keyboard'        => $keyboard,
        'resize_keyboard' => true, 
    ];
}

function getWeather($lat, $lon) 
{
    if (! is_numeric($lat) || ! is_numeric($lon) || 
        $lat < -90 || $lat > 90 || 
        $lon < -180 || $lon > 180) {
        throw new RuntimeException('Некоректні координати');
    }
    
    $params = [
        'lat'   => round((float) $lat, 2), 
        'lon'   => round((float) $lon, 2), 
        'appid' => WEATHER_API_KEY, 
        'units' => 'metric', 
        'lang'  => 'ua', 
    ]; 
    
    $url = 'https://api.openweathermap.org/data/2.5/weather?'
    . http_build_query($params); 
    
    $weather = requestJson($url);
    
    if ((int) ($weather['cod'] ?? 0) !== 200 || 
        ! isset(
            $weather['main']['temp'], 
            $weather['main']['feels_like'], 
            $weather['main']['humidity'], 
            $weather['wind']['speed'], 
            $weather['weather'][0]['description']
        )) {
        throw new RuntimeException('Дані погоди недоступні');
    }
    
    return $weather;
}

function formatWeather($weather, $place) 
{
    $temperature = $weather['main']['temp']; 
    $feelsLike   = $weather['main']['feels_like']; 
    $humidity    = $weather['main']['humidity']; 
    $wind        = $weather['wind']['speed']; 
    $description = $weather['weather'][0]['description']; 
    
    $tip = getWeatherTip($weather);
    
    return "🌤 Погода: {$place}\n\n"
        . "{$description}\n\n"
        . "🌡 Температура: {$temperature} °C\n"
        . "🧥 Відчувається як: {$feelsLike} °C\n"
        . "💧 Вологість: {$humidity} %\n"
        . "💨 Вітер: {$wind} м/с\n\n"
        . "💡 Порада: {$tip}\n\n"
        . "Дані: OpenWeather — https://openweathermap.org/";
}

function sendWeather($chatId, $lat, $lon, $place) 
{
    try { 
        $weather = getWeather($lat, $lon); 
        $text    = formatWeather($weather, $place);
    } catch (RuntimeException $e) {
        error_log('Не вдалося отримати дані OpenWeather'); 
        
        sendMessage(
            $chatId, 
            'Не вдалося отримати погоду. Спробуй пізніше.', 
            weatherMenu()
        );
        return;
    }
    //--------------------------
    $icon = $weather['weather'][0]['icon'] ?? '';
    
    if (preg_match('/^[0-9]{2}[dn]$/', $icon)) {
        try {
            telegram('sendPhoto', [
                'chat_id' => $chatId, 
                'photo'   => "https://openweathermap.org/img/wn/{$icon}@2x.png", 
                'caption'      => $text, 
                'reply_markup' => weatherMenu(), 
            ]);
            return;
        } catch (RuntimeException $e) { 
            // Якщо зображення недоступне, надсилаємо текст.
        }
    }
    
//--------------------------------
    sendMessage($chatId, $text, weatherMenu());
}

function getWeatherTip($weather) 
{
    $temp      = $weather['main']['temp']; 
    $condition = $weather['weather'][0]['main'] ?? '';
    
    if ($condition === 'Thunderstorm') {
        return 'За грози краще відкласти прогулянку.';
    }
    
    if ($condition === 'Rain' || $condition === 'Drizzle') {
        return 'Не забудь парасольку!';
    }
    
    if ($condition === 'Snow' || $temp < 0) {
        return 'Не забудь теплу куртку та рукавички!';
    }
    
    if ($temp < 10) {
        return 'Варто взяти теплу куртку.';
    }
    
    if ($temp >= 25) {
        return 'Не забудь взяти воду на прогулянку.';
    }
    
    return 'Приємної прогулянки!';
}

function allowAiRequest($chatId, $interval = 10)
{
    $file = __DIR__ . '/.ai_rate_limit.json';
    $fp   = @fopen($file, 'c+');

    if ($fp === false) {
        throw new RuntimeException('Не вдалося відкрити файл обмеження запитів');
    }

    try {
        if (! flock($fp, LOCK_EX)) {
            throw new RuntimeException('Не вдалося заблокувати файл обмеження запитів');
        }

        rewind($fp);
        $raw = stream_get_contents($fp);
        $data = is_string($raw) && $raw !== ''
            ? json_decode($raw, true)
            : [];

        if (! is_array($data)) {
            $data = [];
        }

        $now = time();
        $key = hash('sha256', (string) $chatId);
        $fresh = [];

        foreach ($data as $storedKey => $timestamp) {
            if (! is_string($storedKey)) {
                continue;
            }

            if (is_int($timestamp) || ctype_digit((string) $timestamp)) {
                $timestamp = (int) $timestamp;

                if ($now - $timestamp < 3600) {
                    $fresh[$storedKey] = $timestamp;
                }
            }
        }

        if (isset($fresh[$key]) && ($now - $fresh[$key]) < $interval) {
            return false;
        }

        $fresh[$key] = $now;
        $encoded = json_encode($fresh);

        if ($encoded === false) {
            throw new RuntimeException('Не вдалося зберегти час запиту до ШІ');
        }

        rewind($fp);
        ftruncate($fp, 0);

        if (fwrite($fp, $encoded) === false) {
            throw new RuntimeException('Не вдалося зберегти час запиту до ШІ');
        }

        fflush($fp);

        return true;
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function buildWeatherAiContext($weather)
{
    return [
        'description'      => (string) ($weather['weather'][0]['description'] ?? ''),
        'condition'        => (string) ($weather['weather'][0]['main'] ?? ''),
        'temperature_c'    => $weather['main']['temp'] ?? null,
        'feels_like_c'     => $weather['main']['feels_like'] ?? null,
        'humidity_percent' => $weather['main']['humidity'] ?? null,
        'wind_speed_ms'    => $weather['wind']['speed'] ?? null,
    ];
}

function handleAskRequest($chatId, $question)
{
    $question = trim((string) $question);

    if ($question === '') {
        sendMessage(
            $chatId,
            "Напиши запитання після команди, наприклад:\n"
                . '/ask Що вдягти на прогулянку?',
            mainMenu()
        );
        return;
    }

    try {
        if (! allowAiRequest($chatId)) {
            sendMessage(
                $chatId,
                'Зачекай 10 секунд перед наступним запитом до ШІ.',
                mainMenu()
            );
            return;
        }

        $answer = askAI($question);
        sendMessage($chatId, $answer, mainMenu());
    } catch (RuntimeException $e) {
        error_log('Не вдалося отримати відповідь ШІ');
        sendMessage(
            $chatId,
            'Не вдалося отримати відповідь ШІ. Спробуй пізніше.',
            mainMenu()
        );
    }
}

function handleConsultantRequest($chatId)
{
    sendMessage(
        $chatId,
        "💬 Консультант клубу\n"
            . 'Напиши своє запитання звичайним текстом, наприклад: '
            . "«Скільки коштує міська фотопрогулянка?»\n"
            . 'Розповім про послуги, ціни та правила участі Weekend Club. '
            . 'Не бронюю місця й не приймаю оплату — для запису звернися до адміністратора.',
        mainMenu()
    );
}

function getAdviceHint()
{
    $names = [];

    foreach (getCities() as $city) {
        $names[] = $city[0];
    }

    return "Напиши команду так: /advice Київ\n"
        . 'Доступні міста: ' . implode(', ', $names) . '.';
}

function handleAdviceRequest($chatId, $cityInput)
{
    $key = mb_strtolower(trim((string) $cityInput), 'UTF-8');
    $key = rtrim($key, "!? .");
    $cities = getCities();

    if ($key === '' || ! isset($cities[$key])) {
        sendMessage($chatId, getAdviceHint(), mainMenu());
        return;
    }

    $city = $cities[$key];

    sendWeatherAdvice($chatId, $city[1], $city[2], $city[0]);
}

function sendWeatherAdvice($chatId, $lat, $lon, $place)
{
    try {
        $weather = getWeather($lat, $lon);
        $text    = formatWeather($weather, $place);
    } catch (RuntimeException $e) {
        error_log('Не вдалося отримати дані OpenWeather');
        sendMessage(
            $chatId,
            'Не вдалося отримати погоду. Спробуй пізніше.',
            weatherMenu()
        );
        return;
    }

    try {
        if (! allowAiRequest($chatId)) {
            sendMessage($chatId, $text, weatherMenu());
            return;
        }

        $advice = askAI(
            'Дай коротку практичну пораду, спираючись на ці погодні дані.',
            buildWeatherAiContext($weather)
        );
        $advice = trim($advice);

        if ($advice !== '') {
            $text .= "\n\n💡 ШІ-порада:\n" . $advice;
        }
    } catch (RuntimeException $e) {
        error_log('Не вдалося отримати ШІ-пораду');
    }

    sendMessage($chatId, $text, weatherMenu());
}