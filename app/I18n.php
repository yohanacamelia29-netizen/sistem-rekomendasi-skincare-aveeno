<?php
/**
 * Lightweight backend translator. English, Bahasa Indonesia, Español and Français.
 */
class I18n
{
    public static $supported = ['en', 'id', 'es', 'fr'];
    private static $current = 'en';
    private static $backend = null;
    private static $content = null;

    public static function valid($code): string
    {
        $code = strtolower((string) $code);
        return in_array($code, self::$supported, true) ? $code : 'en';
    }

    public static function setCurrent($code): void
    {
        self::$current = self::valid($code);
    }

    public static function current(): string
    {
        return self::$current;
    }

    private static function loadBackend(): void
    {
        if (self::$backend === null) {
            self::$backend = require APP_DIR . '/i18n_backend.php';
        }
    }

    private static function loadContent(): void
    {
        if (self::$content === null) {
            self::$content = require APP_DIR . '/i18n_content.php';
        }
    }

    /**
     * Translate a keyed backend string, replacing {placeholders}.
     */
    public static function t($lang, string $key, array $vars = []): string
    {
        self::loadBackend();
        $lang = self::valid($lang);
        $entry = self::$backend[$key] ?? null;
        if (!$entry) {
            return $key;
        }
        $text = $entry[$lang] ?? $entry['en'] ?? $key;
        foreach ($vars as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }
        return $text;
    }

    public static function tr(string $key, array $vars = [], $lang = null): string
    {
        return self::t($lang ?: self::$current, $key, $vars);
    }

    /**
     * Translate a catalogue phrase (keyed by its English source text).
     */
    public static function content($text, $lang = null): string
    {
        $lang = self::valid($lang ?: self::$current);
        if ($lang === 'en' || !is_string($text) || $text === '') {
            return (string) $text;
        }
        self::loadContent();
        return self::$content[$lang][$text] ?? $text;
    }
}
