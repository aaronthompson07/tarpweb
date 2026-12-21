<?php
declare(strict_types=1);

function ai_default_config(): array
{
    return [
        'provider' => 'gemini',
        'model' => 'gemini-3.5-flash-lite',
        'api_key' => '',
    ];
}

function ai_config(): array
{
    $config = store_read('ai.json');
    return array_merge(ai_default_config(), $config);
}

function ai_configured(): bool
{
    return trim((string) (ai_config()['api_key'] ?? '')) !== '';
}

function ai_key_hint(): string
{
    $key = trim((string) (ai_config()['api_key'] ?? ''));
    if ($key === '') {
        return '';
    }
    return 'Saved key ending in ' . substr($key, -4);
}

function ai_save_key(string $apiKey): void
{
    $apiKey = trim($apiKey);
    if ($apiKey === '') {
        throw new RuntimeException('Paste a Gemini API key.');
    }
    if (strlen($apiKey) < 20) {
        throw new RuntimeException('That Gemini API key looks too short.');
    }

    store_update('ai.json', static function (array $config) use ($apiKey): array {
        $config = array_merge(ai_default_config(), $config);
        $config['provider'] = 'gemini';
        $config['api_key'] = $apiKey;
        if (trim((string) ($config['model'] ?? '')) === '') {
            $config['model'] = 'gemini-3.5-flash-lite';
        }
        return $config;
    });
}

function ai_clear_key(): void
{
    store_update('ai.json', static function (array $config): array {
        $config = array_merge(ai_default_config(), $config);
        $config['api_key'] = '';
        return $config;
    });
}

function gemini_fix_report(string $report): string
{
    $report = trim($report);
    if ($report === '') {
        throw new RuntimeException('Paste or type a report first.');
    }
    if (mb_strlen($report) < 20) {
        throw new RuntimeException('Enter at least 20 characters so there is a report to fix.');
    }
    if (mb_strlen($report) > 8000) {
        throw new RuntimeException('Keep the report under 8,000 characters.');
    }
    if (!ai_configured()) {
        throw new RuntimeException('Gemini is not set up yet. High Command can add the API key in Admin.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('This server cannot reach Gemini because PHP cURL is missing.');
    }

    $config = ai_config();
    $models = array_values(array_unique(array_filter([
        (string) ($config['model'] ?? ''),
        'gemini-3.5-flash-lite',
        'gemini-3.1-flash-lite',
        'gemma-4-26b-a4b-it',
    ])));

    $prompt = "You are editing a San Andreas Medical Center staff report.\n"
        . "Fix spelling, grammar, punctuation, and clarity.\n"
        . "Keep the original meaning.\n"
        . "Do not add, remove, or invent names, callsigns, times, locations, injuries, treatments, or other facts.\n"
        . "Keep the same structure and line breaks where practical.\n"
        . "Return only the corrected report text, with no preamble or quotation marks.\n\n"
        . "Report:\n"
        . $report;

    $lastError = 'Gemini could not fix that report.';
    foreach ($models as $model) {
        try {
            return gemini_generate_text($model, (string) $config['api_key'], $prompt);
        } catch (RuntimeException $exception) {
            $lastError = $exception->getMessage();
            if (!str_contains(strtolower($lastError), 'not found') && !str_contains($lastError, '404')) {
                throw $exception;
            }
        }
    }

    throw new RuntimeException($lastError);
}

function gemini_generate_text(string $model, string $apiKey, string $prompt): string
{
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';
    $payload = json_encode([
        'contents' => [
            [
                'role' => 'user',
                'parts' => [
                    ['text' => $prompt],
                ],
            ],
        ],
        'generationConfig' => [
            'temperature' => 0.2,
        ],
    ], JSON_UNESCAPED_UNICODE);

    $curl = curl_init($url);
    $curlOptions = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $apiKey,
        ],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    $caFile = dirname(__DIR__) . '/storage/cacert.pem';
    if (is_file($caFile)) {
        $curlOptions[CURLOPT_CAINFO] = $caFile;
    }
    curl_setopt_array($curl, $curlOptions);

    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($response === false) {
        throw new RuntimeException('Could not reach Gemini. ' . $curlError);
    }

    $data = json_decode($response, true);
    if ($status === 404) {
        throw new RuntimeException('Gemini model not found: ' . $model);
    }
    if ($status === 429) {
        throw new RuntimeException('Gemini free limit reached. Try again later.');
    }
    if ($status === 400 || $status === 401 || $status === 403) {
        throw new RuntimeException('Gemini rejected the API key or request. High Command can check the key in Admin.');
    }
    if ($status < 200 || $status >= 300 || !is_array($data)) {
        $message = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
        throw new RuntimeException($message !== '' ? $message : 'Gemini could not fix that report.');
    }

    $text = '';
    foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
        if (!empty($part['thought'])) {
            continue;
        }
        if (isset($part['text'])) {
            $text .= (string) $part['text'];
        }
    }

    $text = trim($text);
    $text = preg_replace('/^```(?:\w+)?\s*|\s*```$/', '', $text) ?? $text;
    $text = trim($text);
    if ($text === '') {
        throw new RuntimeException('Gemini returned an empty correction. Try again.');
    }

    return $text;
}
