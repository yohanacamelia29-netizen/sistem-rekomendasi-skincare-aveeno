<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');

$action = isset($_GET['action']) ? (string) $_GET['action'] : '';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

try {
    switch ($action) {
        case 'session':
            json_response(['ok' => true] + session_payload(current_user()));

        case 'register':
            // Public auth endpoints stay usable even if a stateless deployment
            // hands the request to a fresh worker with a new session.
            require_post($method);
            $data = read_json_body();
            $user = Auth::register($data);
            json_response(['ok' => true] + session_payload($user));

        case 'login':
            require_post($method);
            $data = read_json_body();
            $user = Auth::login($data);
            json_response(['ok' => true] + session_payload($user));

        case 'logout':
            require_post($method);
            require_csrf();
            Auth::logout();
            $_SESSION['csrf'] = bin2hex(random_bytes(24));
            json_response(['ok' => true, 'csrf' => $_SESSION['csrf']]);

        case 'profile_save':
            require_post($method);
            $user = require_auth();
            require_csrf();
            $previousProfile = Auth::profile((int) $user['id']);
            $profile = Auth::saveProfile((int) $user['id'], read_json_body());
            I18n::setCurrent($profile['language'] ?? 'en');
            if (($previousProfile['language'] ?? 'en') !== ($profile['language'] ?? 'en')) {
                // Cached checks and routines were written in the previous language.
                $del = Database::pdo()->prepare('DELETE FROM compatibility_checks WHERE user_id = ?');
                $del->execute([(int) $user['id']]);
            }
            $refresh = recompute_latest_analysis((int) $user['id'], $profile);
            json_response(['ok' => true, 'profile' => $profile] + $refresh);

        case 'analyze':
            require_post($method);
            $user = require_auth();
            require_csrf();
            handle_analyze((int) $user['id'], read_json_body());

        case 'recommendations':
            $user = require_auth();
            $latest = latest_analysis((int) $user['id']);
            if (!$latest) json_error('No skin analysis found yet.', 404);
            json_response(['ok' => true, 'recommendations' => recommendations_for_analysis((int) $latest['id']), 'analysis' => analysis_public($latest, false)]);

        case 'routine_get':
            $user = require_auth();
            json_response(['ok' => true, 'routine' => routine_for_user((int) $user['id'])]);

        case 'routine_save':
            require_post($method);
            $user = require_auth();
            require_csrf();
            $routine = save_routine_for_user((int) $user['id']);
            json_response(['ok' => true, 'routine' => $routine]);

        case 'compatibility_check':
            require_post($method);
            $user = require_auth();
            require_csrf();
            $data = read_json_body();
            $ids = $data['product_ids'] ?? [];
            if (!is_array($ids)) json_error('Choose two products to compare.', 422);
            $ids = array_values(array_unique(array_map('intval', $ids)));
            if (count($ids) < 2) json_error('Choose at least two different products.', 422);
            if (count($ids) > 3) json_error('Compare up to three products at a time.', 422);
            $catalogue = all_products();
            $chosen = [];
            foreach ($ids as $id) {
                if (!isset($catalogue[$id])) json_error('One of the selected products was not found.', 404);
                $chosen[] = $catalogue[$id];
            }
            $profile = Auth::profile((int) $user['id']);
            $result = CompatibilityEngine::check($chosen, $profile);
            $stmt = Database::pdo()->prepare('INSERT INTO compatibility_checks (user_id, product_ids, status, message, reasons, cautions, score, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([
                (int) $user['id'],
                json_encode($result['product_ids']),
                $result['status'],
                $result['message'],
                json_encode($result['reasons'], JSON_UNESCAPED_UNICODE),
                json_encode($result['cautions'], JSON_UNESCAPED_UNICODE),
                $result['score'],
                now_iso(),
            ]);
            $result['id'] = (int) Database::pdo()->lastInsertId();
            $result['created_at'] = now_iso();
            $result['products'] = array_map(function ($p) { return product_public($p); }, $chosen);
            json_response(['ok' => true, 'compatibility' => $result]);

        case 'compatibility_default':
            $user = require_auth();
            $catalogue = all_products();
            $profile = Auth::profile((int) $user['id']);
            $result = CompatibilityEngine::check([$catalogue[3], $catalogue[15]], $profile);
            $result['products'] = [product_public($catalogue[3]), product_public($catalogue[15])];
            json_response(['ok' => true, 'compatibility' => $result]);

        case 'account_overview':
            $user = require_auth();
            json_response(['ok' => true] + account_overview((int) $user['id']));

        case 'analysis_delete':
            require_post($method);
            $user = require_auth();
            require_csrf();
            $data = read_json_body();
            delete_analysis((int) $user['id'], (int) ($data['id'] ?? 0));
            json_response(['ok' => true] + account_overview((int) $user['id']));

        case 'routine_delete':
            require_post($method);
            $user = require_auth();
            require_csrf();
            $data = read_json_body();
            $stmt = Database::pdo()->prepare('DELETE FROM routines WHERE id = ? AND user_id = ?');
            $stmt->execute([(int) ($data['id'] ?? 0), (int) $user['id']]);
            json_response(['ok' => true] + account_overview((int) $user['id']));

        case 'account_delete':
            require_post($method);
            $user = require_auth();
            require_csrf();
            $data = read_json_body();
            $password = (string) ($data['password'] ?? '');
            $stmt = Database::pdo()->prepare('SELECT password_hash FROM users WHERE id = ?');
            $stmt->execute([(int) $user['id']]);
            $hash = $stmt->fetchColumn();
            if (!$hash || !password_verify($password, $hash)) {
                json_error('Password is incorrect.', 401);
            }
            delete_all_user_uploads((int) $user['id']);
            $stmt = Database::pdo()->prepare('DELETE FROM users WHERE id = ?');
            $stmt->execute([(int) $user['id']]);
            Auth::logout();
            session_start();
            $_SESSION['csrf'] = bin2hex(random_bytes(24));
            json_response(['ok' => true, 'csrf' => $_SESSION['csrf']]);

        case 'analysis_photo':
            $user = require_auth();
            $id = (int) ($_GET['id'] ?? 0);
            $stmt = Database::pdo()->prepare('SELECT image_file, image_mime FROM analyses WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, (int) $user['id']]);
            $row = $stmt->fetch();
            if (!$row) json_error('Photo not found.', 404);
            $path = UPLOAD_DIR . DIRECTORY_SEPARATOR . basename($row['image_file']);
            if (!is_file($path)) json_error('Photo not found.', 404);
            header('Content-Type: ' . $row['image_mime']);
            header('Content-Length: ' . filesize($path));
            header('Cache-Control: private, max-age=300');
            readfile($path);
            exit;

        default:
            json_error('Unknown API action.', 404);
    }
} catch (Throwable $e) {
    error_log('API error [' . $action . ']: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    json_error('Something went wrong on our side. Please try again.', 500);
}

// ----------------------------------------------------------------------------- helpers

function require_post(string $method): void
{
    if ($method !== 'POST') {
        json_error('This action requires POST.', 405);
    }
}

function session_payload(?array $user): array
{
    $payload = [
        'csrf' => $_SESSION['csrf'],
        'user' => null,
        'profile' => null,
        'products' => [],
        'latest_analysis' => null,
        'recommendations' => [],
        'routine' => null,
        'compatibility' => null,
        'ai' => [
            'enabled' => AIService::enabled(),
            'engine' => AIService::engineLabel(),
        ],
    ];
    if (!$user) {
        I18n::setCurrent('en');
        $payload['products'] = array_values(array_map('product_public', all_products()));
        return $payload;
    }
    $userId = (int) $user['id'];
    $payload['profile'] = Auth::profile($userId);
    I18n::setCurrent($payload['profile']['language'] ?? 'en');
    $payload['products'] = array_values(array_map('product_public', all_products()));
    $payload['user'] = [
        'id' => $userId,
        'name' => $user['name'],
        'email' => $user['email'],
        'created_at' => $user['created_at'],
    ];
    $latest = latest_analysis($userId);
    if ($latest) {
        $payload['latest_analysis'] = analysis_public($latest);
        $payload['recommendations'] = recommendations_for_analysis((int) $latest['id']);
        $payload['routine'] = routine_for_user($userId, $latest, $payload['recommendations']);
    }
    $payload['compatibility'] = latest_compatibility($userId);
    return $payload;
}

function latest_analysis(int $userId): ?array
{
    $stmt = Database::pdo()->prepare('SELECT * FROM analyses WHERE user_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function analysis_public(array $row, bool $withPhoto = true): array
{
    $result = json_decode($row['result'], true) ?: [];
    if (empty($result['score_code'])) {
        $score = (int) ($result['skin_health_score'] ?? 0);
        $result['score_code'] = $score >= 88 ? 'excellent' : ($score >= 74 ? 'good' : ($score >= 58 ? 'fair' : 'needs_care'));
    }
    return [
        'id' => (int) $row['id'],
        'created_at' => $row['created_at'],
        'engine' => $row['engine'],
        'result' => $result,
        'photo_url' => $withPhoto ? ('api.php?action=analysis_photo&id=' . (int) $row['id']) : null,
    ];
}

function recommendations_for_analysis(int $analysisId): array
{
    $stmt = Database::pdo()->prepare('SELECT r.role, r.match_score, r.is_best, r.reasons AS rec_reasons, r.cautions AS rec_cautions, p.*
        FROM recommendations r JOIN products p ON p.id = r.product_id
        WHERE r.analysis_id = ? ORDER BY r.is_best DESC, r.match_score DESC, p.id ASC');
    $stmt->execute([$analysisId]);
    $rows = $stmt->fetchAll();
    $out = [];
    foreach ($rows as $row) {
        $pub = product_public(product_from_row($row));
        $pub['role'] = $row['role'];
        $pub['match_score'] = (int) $row['match_score'];
        $pub['is_best'] = (bool) $row['is_best'];
        $pub['reasons'] = json_decode($row['rec_reasons'], true) ?: [];
        $pub['cautions'] = json_decode($row['rec_cautions'], true) ?: [];
        $out[] = $pub;
    }
    return $out;
}

function routine_for_user(int $userId, ?array $latest = null, ?array $recs = null): ?array
{
    if ($latest === null) {
        $latest = latest_analysis($userId);
        if (!$latest) return null;
    }
    $analysisId = (int) $latest['id'];
    if ($recs === null) {
        $recs = recommendations_for_analysis($analysisId);
    }
    $stmt = Database::pdo()->prepare('SELECT * FROM routines WHERE user_id = ? AND analysis_id = ?');
    $stmt->execute([$userId, $analysisId]);
    $saved = $stmt->fetch();
    if ($saved) {
        $payload = json_decode($saved['payload'], true) ?: [];
        $payload['is_saved'] = true;
        $payload['saved_at'] = $saved['updated_at'];
        $payload['routine_id'] = (int) $saved['id'];
        $payload['analysis_id'] = $analysisId;
        return $payload;
    }
    $profile = Auth::profile($userId);
    $result = json_decode($latest['result'], true) ?: [];
    $payload = RoutineEngine::generate($recs, $profile, $result);
    $payload['is_saved'] = false;
    $payload['saved_at'] = null;
    $payload['routine_id'] = null;
    $payload['analysis_id'] = $analysisId;
    return $payload;
}

function save_routine_for_user(int $userId): array
{
    $latest = latest_analysis($userId);
    if (!$latest) json_error('Complete a skin analysis before saving a routine.', 409);
    $analysisId = (int) $latest['id'];
    $recs = recommendations_for_analysis($analysisId);
    $profile = Auth::profile($userId);
    $result = json_decode($latest['result'], true) ?: [];
    $payload = RoutineEngine::generate($recs, $profile, $result);
    $now = now_iso();
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('INSERT INTO routines (user_id, analysis_id, payload, created_at, updated_at) VALUES (?, ?, ?, ?, ?)
        ON CONFLICT(user_id, analysis_id) DO UPDATE SET payload = excluded.payload, updated_at = excluded.updated_at');
    $stmt->execute([$userId, $analysisId, json_encode($payload, JSON_UNESCAPED_UNICODE), $now, $now]);
    $routine = routine_for_user($userId, $latest, $recs);
    return $routine;
}

function store_analysis_photo(string $bytes, int $userId): string
{
    $src = @imagecreatefromstring($bytes);
    if (!$src) json_error('We could not process that photo. Please try again.', 422);
    $w = imagesx($src);
    $h = imagesy($src);
    $max = 1080;
    $scale = min(1.0, $max / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    $bg = imagecolorallocate($dst, 245, 238, 228);
    imagefill($dst, 0, 0, $bg);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    aveeno_free_image($src);
    $name = 'u' . $userId . '_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.jpg';
    $path = UPLOAD_DIR . DIRECTORY_SEPARATOR . $name;
    if (!imagejpeg($dst, $path, 86)) {
        aveeno_free_image($dst);
        json_error('We could not save that photo. Please try again.', 500);
    }
    aveeno_free_image($dst);
    @chmod($path, 0640);
    return $name;
}

function handle_analyze(int $userId, array $data): void
{
    $cfg = app_config();
    $imageData = (string) ($data['image'] ?? '');
    if (!preg_match('~^data:image/(jpeg|jpg|png|webp);base64,~i', $imageData, $m)) {
        json_error('Please take or upload a valid photo first.', 422);
    }
    $raw = base64_decode(substr($imageData, strlen($m[0])), true);
    if ($raw === false || strlen($raw) < 1000) {
        json_error('The photo data is incomplete. Please take a new photo.', 422);
    }
    if (strlen($raw) > $cfg['max_upload_bytes']) {
        json_error('The photo is too large. Please take a new photo (max 6 MB).', 413);
    }
    $info = @getimagesizefromstring($raw);
    if (!$info || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
        json_error('Please use a JPG, PNG or WEBP photo.', 422);
    }

    // 1) Save the user-confirmed skin profile used for matching.
    $profileInput = $data['profile'] ?? [];
    if (!is_array($profileInput)) $profileInput = [];
    $profile = Auth::saveProfile($userId, $profileInput);
    I18n::setCurrent($profile['language'] ?? 'en');

    // 2) Real image measurements.
    $localMetrics = SkinAnalyzer::measure($raw);

    // 3) Optional external vision model; falls back to local measurements if unavailable.
    $ai = AIService::interpret($raw, $info['mime'], $profile, $localMetrics);
    $engine = !empty($ai['used']) ? (string) $ai['engine'] : 'local-vision-v1';
    $result = SkinAnalyzer::buildResult($localMetrics, $profile, $ai, $engine);

    // 4) Recommendation engine over the 15-product catalogue.
    $recs = RecommendationEngine::generate($profile, $result);

    // 5) Persist photo, analysis and recommendations atomically.
    $photoName = store_analysis_photo($raw, $userId);
    $pdo = Database::pdo();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO analyses (user_id, image_file, image_mime, metrics, result, engine, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $userId,
            $photoName,
            'image/jpeg',
            json_encode($localMetrics),
            json_encode($result, JSON_UNESCAPED_UNICODE),
            $engine,
            now_iso(),
        ]);
        $analysisId = (int) $pdo->lastInsertId();
        $recStmt = $pdo->prepare('INSERT INTO recommendations (user_id, analysis_id, product_id, role, match_score, is_best, reasons, cautions, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($recs as $rec) {
            $recStmt->execute([
                $userId,
                $analysisId,
                (int) $rec['id'],
                $rec['role'],
                (int) $rec['match_score'],
                $rec['is_best'] ? 1 : 0,
                json_encode($rec['reasons'], JSON_UNESCAPED_UNICODE),
                json_encode($rec['cautions'], JSON_UNESCAPED_UNICODE),
                now_iso(),
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        @unlink(UPLOAD_DIR . DIRECTORY_SEPARATOR . $photoName);
        throw $e;
    }

    $row = null;
    $stmt = $pdo->prepare('SELECT * FROM analyses WHERE id = ?');
    $stmt->execute([$analysisId]);
    $row = $stmt->fetch();
    $savedRecs = recommendations_for_analysis($analysisId);
    $routine = routine_for_user($userId, $row, $savedRecs);

    json_response([
        'ok' => true,
        'analysis' => analysis_public($row),
        'recommendations' => $savedRecs,
        'routine' => $routine,
        'profile' => $profile,
        'ai_error' => !empty($ai['error']) ? $ai['error'] : null,
    ]);
}

function latest_compatibility(int $userId): ?array
{
    $stmt = Database::pdo()->prepare('SELECT * FROM compatibility_checks WHERE user_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row) return null;
    $ids = json_decode($row['product_ids'], true) ?: [];
    $catalogue = all_products();
    $products = [];
    foreach ($ids as $id) {
        if (isset($catalogue[(int) $id])) $products[] = product_public($catalogue[(int) $id]);
    }
    if (count($products) < 2) return null;
    $title = $row['status'] === 'compatible' ? I18n::tr('compat.title.compatible') : ($row['status'] === 'caution' ? I18n::tr('compat.title.caution') : I18n::tr('compat.title.not_recommended'));
    return [
        'id' => (int) $row['id'],
        'status' => $row['status'],
        'title' => $title,
        'message' => $row['message'],
        'reasons' => json_decode($row['reasons'], true) ?: [],
        'cautions' => json_decode($row['cautions'], true) ?: [],
        'score' => (int) $row['score'],
        'created_at' => $row['created_at'],
        'product_ids' => array_map('intval', $ids),
        'products' => $products,
    ];
}

function account_overview(int $userId): array
{
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT id, result, engine, created_at FROM analyses WHERE user_id = ? ORDER BY id DESC LIMIT 12');
    $stmt->execute([$userId]);
    $analyses = [];
    foreach ($stmt->fetchAll() as $row) {
        $res = json_decode($row['result'], true) ?: [];
        $scoreCode = $res['score_code'] ?? 'fair';
        $analyses[] = [
            'id' => (int) $row['id'],
            'created_at' => $row['created_at'],
            'score' => $res['skin_health_score'] ?? null,
            'score_code' => $scoreCode,
            'score_label' => I18n::tr('score.' . $scoreCode),
            'skin_type' => skin_type_label($res['skin_type'] ?? 'combination'),
            'engine' => $row['engine'],
            'photo_url' => 'api.php?action=analysis_photo&id=' . (int) $row['id'],
        ];
    }
    $stmt = $pdo->prepare('SELECT id, analysis_id, payload, created_at, updated_at FROM routines WHERE user_id = ? ORDER BY updated_at DESC LIMIT 12');
    $stmt->execute([$userId]);
    $routines = [];
    foreach ($stmt->fetchAll() as $row) {
        $payload = json_decode($row['payload'], true) ?: [];
        $routines[] = [
            'id' => (int) $row['id'],
            'analysis_id' => (int) $row['analysis_id'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
            'morning_steps' => count($payload['morning'] ?? []),
            'night_steps' => count($payload['night'] ?? []),
            'midday' => $payload['midday']['short_name'] ?? null,
        ];
    }
    return ['analyses' => $analyses, 'routines' => $routines];
}

function recompute_latest_analysis(int $userId, array $profile): array
{
    I18n::setCurrent($profile['language'] ?? 'en');
    $latest = latest_analysis($userId);
    if (!$latest) {
        return ['recomputed' => false, 'latest_analysis' => null, 'recommendations' => [], 'routine' => null];
    }
    $analysisId = (int) $latest['id'];
    $metrics = json_decode($latest['metrics'], true) ?: [];
    // The photo measurements stay the same; only the confirmed profile inputs change.
    $result = SkinAnalyzer::buildResult($metrics, $profile, [], 'local-vision-v1');
    $recs = RecommendationEngine::generate($profile, $result);
    $pdo = Database::pdo();
    $wasSaved = false;
    $checkRoutine = $pdo->prepare('SELECT id FROM routines WHERE user_id = ? AND analysis_id = ?');
    $checkRoutine->execute([$userId, $analysisId]);
    $wasSaved = (bool) $checkRoutine->fetchColumn();
    $pdo->beginTransaction();
    try {
        $up = $pdo->prepare('UPDATE analyses SET result = ?, engine = ? WHERE id = ? AND user_id = ?');
        $up->execute([json_encode($result, JSON_UNESCAPED_UNICODE), 'local-vision-v1', $analysisId, $userId]);
        $del = $pdo->prepare('DELETE FROM recommendations WHERE analysis_id = ?');
        $del->execute([$analysisId]);
        insert_recommendations($pdo, $userId, $analysisId, $recs);
        // A changed profile invalidates an old saved routine for this analysis so it can be rebuilt and saved again.
        $delRoutine = $pdo->prepare('DELETE FROM routines WHERE user_id = ? AND analysis_id = ?');
        $delRoutine->execute([$userId, $analysisId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    $stmt = $pdo->prepare('SELECT * FROM analyses WHERE id = ?');
    $stmt->execute([$analysisId]);
    $row = $stmt->fetch();
    $savedRecs = recommendations_for_analysis($analysisId);
    $routine = routine_for_user($userId, $row, $savedRecs);
    if ($wasSaved && empty($routine['is_saved'])) {
        // Keep the routine saved across profile/language edits, now written in the new language.
        $routine = save_routine_for_user($userId);
    }
    return ['recomputed' => true, 'latest_analysis' => analysis_public($row), 'recommendations' => $savedRecs, 'routine' => $routine];
}

function insert_recommendations(PDO $pdo, int $userId, int $analysisId, array $recs): void
{
    $recStmt = $pdo->prepare('INSERT INTO recommendations (user_id, analysis_id, product_id, role, match_score, is_best, reasons, cautions, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($recs as $rec) {
        $recStmt->execute([
            $userId,
            $analysisId,
            (int) $rec['id'],
            $rec['role'],
            (int) $rec['match_score'],
            $rec['is_best'] ? 1 : 0,
            json_encode($rec['reasons'], JSON_UNESCAPED_UNICODE),
            json_encode($rec['cautions'], JSON_UNESCAPED_UNICODE),
            now_iso(),
        ]);
    }
}

function delete_analysis(int $userId, int $analysisId): void
{
    $stmt = Database::pdo()->prepare('SELECT image_file FROM analyses WHERE id = ? AND user_id = ?');
    $stmt->execute([$analysisId, $userId]);
    $file = $stmt->fetchColumn();
    if ($file === false) json_error('Analysis not found.', 404);
    $stmt = Database::pdo()->prepare('DELETE FROM analyses WHERE id = ? AND user_id = ?');
    $stmt->execute([$analysisId, $userId]);
    $path = UPLOAD_DIR . DIRECTORY_SEPARATOR . basename((string) $file);
    if (is_file($path)) @unlink($path);
}

function delete_all_user_uploads(int $userId): void
{
    $stmt = Database::pdo()->prepare('SELECT image_file FROM analyses WHERE user_id = ?');
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $file) {
        $path = UPLOAD_DIR . DIRECTORY_SEPARATOR . basename((string) $file);
        if (is_file($path)) @unlink($path);
    }
}
