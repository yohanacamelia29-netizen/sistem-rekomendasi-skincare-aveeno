<?php
/**
 * Optional real vision-model integration.
 *
 * Set AVEENO_AI_API_KEY (and optionally AVEENO_AI_BASE_URL / AVEENO_AI_MODEL), or create
 * storage/ai_config.json: {"api_key":"...","base_url":"https://api.openai.com/v1","model":"gpt-4o-mini"}.
 * Any OpenAI-compatible chat-completions endpoint with vision support can be used.
 * When it is not configured or unreachable, the app uses its local image-analysis engine.
 */
class AIService
{
    public static function config(): array
    {
        $cfg = app_config();
        $file = STORAGE_DIR . DIRECTORY_SEPARATOR . 'ai_config.json';
        if (is_file($file)) {
            $json = json_decode((string) @file_get_contents($file), true);
            if (is_array($json)) {
                if (!empty($json['api_key'])) $cfg['ai_api_key'] = (string) $json['api_key'];
                if (!empty($json['base_url'])) $cfg['ai_base_url'] = rtrim((string) $json['base_url'], '/');
                if (!empty($json['model'])) $cfg['ai_model'] = (string) $json['model'];
            }
        }
        return $cfg;
    }

    public static function enabled(): bool
    {
        $cfg = self::config();
        return $cfg['ai_api_key'] !== '' && function_exists('curl_init');
    }

    public static function engineLabel(): string
    {
        $cfg = self::config();
        return self::enabled() ? ('Vision AI · ' . $cfg['ai_model'] . ' + local measurements') : 'Local Vision AI v1';
    }

    public static function interpret(string $bytes, string $mime, array $profile, array $localMetrics): array
    {
        $cfg = self::config();
        $fallback = ['used' => false, 'engine' => 'local-vision-v1', 'error' => null];
        if ($cfg['ai_api_key'] === '' || !function_exists('curl_init')) {
            return $fallback;
        }

        $dataUrl = self::toDataUrl($bytes, $mime);
        if ($dataUrl === null) {
            return $fallback;
        }

        $system = 'You are the vision interpretation module inside a cosmetic skincare recommendation app. '
            . 'Assess ONLY visible cosmetic appearance in the photo: redness, uneven-looking tone, surface texture and surface shine. '
            . 'Do not diagnose any disease, do not mention medical conditions, do not invent products or ingredients, and do not claim certainty. '
            . 'Skin type and sensitivity come from the user and must not be changed. Return strict JSON only, with no markdown.';

        $userText = 'User-confirmed profile: skin type = ' . $profile['skin_type']
            . '; sensitivity = ' . $profile['sensitivity']
            . '; stated concerns = ' . implode(', ', $profile['concerns'] ?: ['none'])
            . '; preferred output language code = ' . I18n::valid($profile['language'] ?? 'en') . ".\n"
            . 'Local image measurements for reference (0–100 scale): ' . json_encode([
                'redness' => $localMetrics['redness'],
                'unevenness' => $localMetrics['unevenness'],
                'texture' => $localMetrics['texture'],
                'shine' => $localMetrics['shine'],
                'brightness' => $localMetrics['brightness'],
            ]) . ".\n"
            . 'Return JSON with exactly these keys: '
            . '{"visible_redness": number 0-100, "visible_uneven_tone": number 0-100, "visible_texture": number 0-100, '
            . '"visible_shine": number 0-100, "confidence": number 0-100, '
            . '"observations": array of up to 3 short plain-language cosmetic observations, '
            . '"summary": one supportive paragraph of 2-3 sentences (max 75 words) explaining the visible cues together with the user-confirmed skin type and sensitivity and what kind of care may suit them. '
            . 'Write observations and summary in the preferred output language code given above. '
            . 'Never give a medical diagnosis, never promise treatment or cure, and never contradict the user-confirmed skin type or sensitivity.}';

        $payload = [
            'model' => $cfg['ai_model'],
            'temperature' => 0.2,
            'max_tokens' => 500,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => [
                    ['type' => 'text', 'text' => $userText],
                    ['type' => 'image_url', 'image_url' => ['url' => $dataUrl, 'detail' => 'low']],
                ]],
            ],
        ];

        $ch = curl_init($cfg['ai_base_url'] . '/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $cfg['ai_api_key'],
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT => (int) $cfg['ai_timeout'],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        if (PHP_VERSION_ID < 80500) {
            curl_close($ch);
        }

        if ($response === false || $status < 200 || $status >= 300) {
            error_log('Aveeno AI provider unavailable: HTTP ' . $status . ' ' . $curlError);
            return array_merge($fallback, ['error' => 'provider_unavailable']);
        }
        $decoded = json_decode($response, true);
        $content = $decoded['choices'][0]['message']['content'] ?? '';
        if (is_array($content)) {
            $content = implode('', array_map(function ($part) { return is_array($part) ? ($part['text'] ?? '') : (string) $part; }, $content));
        }
        $parsed = self::parseJson((string) $content);
        if (!$parsed) {
            error_log('Aveeno AI provider returned an unparseable response.');
            return array_merge($fallback, ['error' => 'invalid_response']);
        }

        $metrics = [
            'redness' => self::num($parsed['visible_redness'] ?? null, $localMetrics['redness']),
            'unevenness' => self::num($parsed['visible_uneven_tone'] ?? ($parsed['visible_unevenness'] ?? null), $localMetrics['unevenness']),
            'texture' => self::num($parsed['visible_texture'] ?? null, $localMetrics['texture']),
            'shine' => self::num($parsed['visible_shine'] ?? null, $localMetrics['shine']),
        ];
        $observations = [];
        if (!empty($parsed['observations']) && is_array($parsed['observations'])) {
            foreach ($parsed['observations'] as $obs) {
                if (is_string($obs) && trim($obs) !== '') {
                    $observations[] = mb_substr(trim($obs), 0, 180);
                }
            }
        }
        $summary = isset($parsed['summary']) && is_string($parsed['summary']) ? trim($parsed['summary']) : '';
        if (mb_strlen($summary) > 700) {
            $summary = mb_substr($summary, 0, 700);
        }
        // Basic safety: reject summaries that claim a diagnosis or cure.
        if (preg_match('/\b(diagnos(is|e|ed|ing)|cure[sd]?|heal(s|ed)? (eczema|acne|rosacea)|you have (eczema|rosacea|acne|dermatitis))\b/i', $summary)) {
            $summary = '';
        }
        if ($summary === '') {
            return array_merge($fallback, ['error' => 'unsafe_or_empty_summary']);
        }

        return [
            'used' => true,
            'engine' => 'ai:' . $cfg['ai_model'] . '+local-vision-v1',
            'model' => $cfg['ai_model'],
            'metrics' => $metrics,
            'confidence' => self::num($parsed['confidence'] ?? null, 70),
            'observations' => $observations,
            'summary' => $summary,
            'error' => null,
        ];
    }

    private static function num($value, $fallback): int
    {
        if (!is_numeric($value)) {
            return (int) $fallback;
        }
        return (int) round(clamp_num((float) $value, 0, 100));
    }

    private static function parseJson(string $text): ?array
    {
        $text = trim($text);
        $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
        $text = preg_replace('/\s*```$/', '', $text);
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        $json = substr($text, $start, $end - $start + 1);
        $data = json_decode($json, true);
        return is_array($data) ? $data : null;
    }

    private static function toDataUrl(string $bytes, string $mime): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if (!$src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $max = 768;
        $scale = min(1.0, $max / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        aveeno_free_image($src);
        ob_start();
        imagejpeg($dst, null, 82);
        $jpeg = (string) ob_get_clean();
        aveeno_free_image($dst);
        return 'data:image/jpeg;base64,' . base64_encode($jpeg);
    }
}
