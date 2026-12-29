<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_DIR', __DIR__);
define('BUNDLED_STORAGE_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'storage');
// On Vercel (or any read-only deployment) the bundled storage is copied to /tmp once per
// function instance so SQLite, sessions and uploaded photos keep working during that instance.
$aveenoServerless = (getenv('VERCEL') === '1' || getenv('VERCEL_ENV') !== false || !is_writable(BUNDLED_STORAGE_DIR));
define('AVEENO_SERVERLESS', $aveenoServerless);
define('STORAGE_DIR', $aveenoServerless ? rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'aveeno-storage' : BUNDLED_STORAGE_DIR);
define('DB_PATH', STORAGE_DIR . DIRECTORY_SEPARATOR . 'aveeno.sqlite');
define('UPLOAD_DIR', STORAGE_DIR . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'analyses');
define('PUBLIC_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'public');

if (!is_dir(STORAGE_DIR)) {
    @mkdir(STORAGE_DIR, 0775, true);
}
if (!is_dir(UPLOAD_DIR)) {
    @mkdir(UPLOAD_DIR, 0775, true);
}
if ($aveenoServerless) {
    // Seed the writable /tmp copy with the bundled demo database and private uploads.
    if (!is_file(DB_PATH) && is_file(BUNDLED_STORAGE_DIR . DIRECTORY_SEPARATOR . 'aveeno.sqlite')) {
        if (!@copy(BUNDLED_STORAGE_DIR . DIRECTORY_SEPARATOR . 'aveeno.sqlite', DB_PATH)) {
            error_log('Aveeno: could not seed the temporary SQLite database.');
        }
    }
    $bundledUploads = BUNDLED_STORAGE_DIR . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'analyses';
    if (is_dir($bundledUploads)) {
        foreach ((array) glob($bundledUploads . DIRECTORY_SEPARATOR . '*') as $bundledFile) {
            if (is_file($bundledFile) && !is_file(UPLOAD_DIR . DIRECTORY_SEPARATOR . basename($bundledFile))) {
                @copy($bundledFile, UPLOAD_DIR . DIRECTORY_SEPARATOR . basename($bundledFile));
            }
        }
    }
}

require_once APP_DIR . '/Database.php';
require_once APP_DIR . '/I18n.php';
require_once APP_DIR . '/SkinAnalyzer.php';
require_once APP_DIR . '/RecommendationEngine.php';
require_once APP_DIR . '/RoutineEngine.php';
require_once APP_DIR . '/CompatibilityEngine.php';
require_once APP_DIR . '/AIService.php';
require_once APP_DIR . '/Auth.php';

date_default_timezone_set('UTC');

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $sessionLifetime = 60 * 86400; // keep users signed in for 60 days
    @ini_set('session.gc_maxlifetime', (string) $sessionLifetime);
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => $sessionLifetime,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $secure,
        ]);
    } else {
        session_set_cookie_params($sessionLifetime, '/', '', $secure, true);
    }
    session_name('aveeno_sid');
    session_start();
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(24));
}

function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = [
            // Optional: connect any OpenAI-compatible vision/text model for the photo interpretation.
            'ai_api_key' => getenv('AVEENO_AI_API_KEY') ?: '',
            'ai_base_url' => rtrim(getenv('AVEENO_AI_BASE_URL') ?: 'https://api.openai.com/v1', '/'),
            'ai_model' => getenv('AVEENO_AI_MODEL') ?: 'gpt-4o-mini',
            'ai_timeout' => 35,
            'max_upload_bytes' => 6 * 1024 * 1024,
        ];
    }
    return $config;
}

function json_response($data, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $message, int $status = 400, array $extra = []): void
{
    json_response(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST ?: [];
    }
    if (strlen($raw) > 10 * 1024 * 1024) {
        json_error('Request is too large.', 413);
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        json_error('Invalid JSON request body.', 400);
    }
    return $data;
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id']) && !empty($_COOKIE['aveeno_remember'])) {
        // Session expired or a new worker started: silently restore from the remember cookie.
        Auth::rememberLogin();
    }
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = Database::pdo()->prepare('SELECT u.id, u.name, u.email, u.auth_provider, u.created_at, COALESCE(p.language, \'en\') AS language
        FROM users u LEFT JOIN profiles p ON p.user_id = u.id WHERE u.id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();
    if ($user) {
        I18n::setCurrent($user['language'] ?? 'en');
    }
    return $user ?: null;
}

function require_auth(): array
{
    $user = current_user();
    if (!$user) {
        json_error('Please log in to continue.', 401);
    }
    I18n::setCurrent($user['language'] ?? 'en');
    return $user;
}

function require_csrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$token || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string) $token)) {
        json_error('Your session has expired. Please refresh and try again.', 419);
    }
}

function now_iso(): string
{
    return gmdate('c');
}

function product_from_row(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'slug' => $row['slug'],
        'name' => $row['name'],
        'short_name' => $row['short_name'],
        'line' => $row['line'],
        'category' => $row['category'],
        'filter_group' => $row['filter_group'],
        'card_desc' => $row['card_desc'],
        'description' => $row['description'],
        'ingredients' => json_decode($row['ingredients'], true) ?: [],
        'active_tags' => json_decode($row['active_tags'], true) ?: [],
        'role_tags' => json_decode($row['role_tags'], true) ?: [],
        'skin_fit' => json_decode($row['skin_fit'], true) ?: [],
        'helps' => json_decode($row['helps'], true) ?: [],
        'schedule' => json_decode($row['schedule'], true) ?: [],
        'frequency' => $row['frequency'],
        'order_step' => (int) $row['order_step'],
        'cautions' => json_decode($row['cautions'], true) ?: [],
        'source_url' => $row['source_url'],
        'image' => $row['image'],
        'image_style' => $row['image_style'],
        'image_source_url' => $row['image_source_url'],
        'data_verified' => (bool) $row['data_verified'],
    ];
}

function all_products(): array
{
    static $products = null;
    if ($products === null) {
        $rows = Database::pdo()->query('SELECT * FROM products ORDER BY id ASC')->fetchAll();
        $products = [];
        foreach ($rows as $row) {
            $products[(int) $row['id']] = product_from_row($row);
        }
    }
    return $products;
}

function product_public(array $product, ?string $lang = null): array
{
    $lang = I18n::valid($lang ?: I18n::current());
    // Localise catalogue copy; product names and ingredient INCI names stay in their official form.
    $product['card_desc'] = I18n::content($product['card_desc'], $lang);
    $product['description'] = I18n::content($product['description'], $lang);
    $product['category'] = I18n::content($product['category'], $lang);
    $product['frequency'] = I18n::content($product['frequency'], $lang);
    foreach ($product['ingredients'] as &$ingredient) {
        if (isset($ingredient['function'])) {
            $ingredient['function'] = I18n::content($ingredient['function'], $lang);
        }
    }
    unset($ingredient);
    $product['cautions'] = array_map(function ($c) use ($lang) { return I18n::content($c, $lang); }, $product['cautions']);

    // Add labels and derived helpers used by the interface.
    $product['suitable_labels'] = array_map(function ($key) use ($lang) {
        return I18n::t($lang, 'skin_suitable.' . $key);
    }, $product['skin_fit'] ? array_keys(array_filter($product['skin_fit'], function ($v) { return $v >= 8; })) : []);
    $product['help_labels'] = array_map(function ($key) use ($lang) {
        $translationKey = $key === 'oiliness' ? 'oil_control' : $key;
        return I18n::t($lang, 'concern.' . $translationKey);
    }, $product['helps']);
    $product['key_ingredients'] = array_slice(array_map(function ($i) { return $i['name']; }, $product['ingredients']), 0, 4);
    $product['image_url'] = $product['image'];
    return $product;
}

function skin_type_label(string $key, ?string $lang = null): string
{
    $lang = I18n::valid($lang ?: I18n::current());
    if ($key === 'sensitive') {
        $map = ['en' => 'Sensitive', 'id' => 'Sensitif', 'es' => 'Sensible', 'fr' => 'Sensible'];
        return $map[$lang] ?? 'Sensitive';
    }
    return I18n::t($lang, 'skin.' . $key);
}

function concern_label(string $key, ?string $lang = null): string
{
    $lang = I18n::valid($lang ?: I18n::current());
    $valid = ['dryness', 'dehydration', 'sensitivity', 'redness', 'oiliness', 'acne', 'uneven_tone', 'dullness', 'texture', 'fine_lines', 'eye_area', 'barrier', 'sun_protection'];
    if (!in_array($key, $valid, true)) {
        return ucfirst(str_replace('_', ' ', $key));
    }
    return I18n::t($lang, 'concern.' . $key);
}

function sensitivity_label(string $key, ?string $lang = null): string
{
    $lang = I18n::valid($lang ?: I18n::current());
    if (!in_array($key, ['low', 'moderate', 'high'], true)) {
        $key = 'moderate';
    }
    return I18n::t($lang, 'sensitivity.' . $key);
}

function clamp_num($value, $min, $max)
{
    return max($min, min($max, $value));
}

/**
 * imagedestroy() is deprecated as of PHP 8.5 (and a no-op since PHP 8.0);
 * only call it on older runtimes so the Vercel PHP 8.5 logs stay clean.
 */
function aveeno_free_image($image): void
{
    if ($image && PHP_VERSION_ID < 80500) {
        imagedestroy($image);
    }
}

function valid_concern(string $c): bool
{
    return in_array($c, ['dryness', 'oiliness', 'acne', 'redness', 'uneven_tone', 'dullness', 'texture', 'fine_lines', 'eye_area'], true);
}
