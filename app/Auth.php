<?php
class Auth
{
    private static function nameFromEmail(string $email): string
    {
        $local = strstr($email, '@', true);
        $name = preg_replace('/[._\-+]+/', ' ', (string) $local);
        $name = trim(preg_replace('/\s+/', ' ', (string) $name));
        if ($name === '') {
            return 'Aveeno Member';
        }
        $name = mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1);
        if (mb_strlen($name) < 2) {
            return 'Aveeno Member';
        }
        return mb_substr($name, 0, 60);
    }

    public static function register(array $data): array
    {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        $confirm = (string) ($data['confirm'] ?? '');
        $rawName = trim((string) ($data['name'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            json_error('Please enter a valid email address.', 422);
        }
        $name = $rawName !== '' ? $rawName : self::nameFromEmail($email);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            json_error('Please enter your name (2–60 characters).', 422);
        }
        if (strlen($password) < 4) {
            json_error('Password must be at least 4 characters.', 422);
        }
        if (strlen($password) > 72) {
            json_error('Password is too long.', 422);
        }
        if ($confirm !== '' && $password !== $confirm) {
            json_error('Passwords do not match.', 422);
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            json_error('An account with this email already exists. Try logging in.', 409);
        }

        $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, auth_provider, created_at) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), 'email', now_iso()]);
        $userId = (int) $pdo->lastInsertId();
        self::startSession($userId);
        return self::userById($userId);
    }

    public static function login(array $data): array
    {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        if ($email === '' || $password === '') {
            json_error('Please enter your email and password.', 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            json_error('Please enter a valid email address.', 422);
        }
        if (strlen($password) < 4) {
            json_error('Password must be at least 4 characters.', 422);
        }
        if (strlen($password) > 72) {
            json_error('Password is too long.', 422);
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user) {
            // Friendly first-time login: if the email is new, create the account
            // automatically with the password the visitor just chose.
            try {
                $insert = $pdo->prepare('INSERT INTO users (name, email, password_hash, auth_provider, created_at) VALUES (?, ?, ?, ?, ?)');
                $insert->execute([self::nameFromEmail($email), $email, password_hash($password, PASSWORD_DEFAULT), 'email', now_iso()]);
                $userId = (int) $pdo->lastInsertId();
                self::startSession($userId);
                return self::userById($userId);
            } catch (Throwable $e) {
                // Another request created the account at the same moment: fall through and verify.
                $stmt->execute([$email]);
                $user = $stmt->fetch();
                if (!$user) {
                    json_error('Email or password is incorrect.', 401);
                }
            }
        }
        if (($user['password_hash'] ?? '') === '') {
            // Account restored from a remember cookie on a fresh deployment worker:
            // claim it with the password the visitor just entered.
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $up = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $up->execute([$newHash, $user['id']]);
            $user['password_hash'] = $newHash;
        } elseif (!password_verify($password, $user['password_hash'])) {
            json_error('Email or password is incorrect.', 401);
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $up = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $up->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        self::startSession((int) $user['id']);
        return self::userById((int) $user['id']);
    }

    private static function startSession(int $userId): void
    {
        if (function_exists('session_regenerate_id')) {
            @session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $userId;
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
        self::issueRememberCookie($userId);
    }

    private static function rememberSecret(): string
    {
        $env = getenv('AVEENO_APP_SECRET');
        if (is_string($env) && $env !== '') {
            return $env;
        }
        return 'aveeno-skincare-ai-remember-v1-7c1f0b5e';
    }

    private static function b64urlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function b64urlDecode(string $data): string
    {
        $pad = strlen($data) % 4;
        if ($pad) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }

    private static function setRememberCookie(string $value, int $expires): void
    {
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        if (PHP_VERSION_ID >= 70300) {
            setcookie('aveeno_remember', $value, [
                'expires' => $expires,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } else {
            setcookie('aveeno_remember', $value, $expires, '/', '', $secure, true);
        }
    }

    private static function issueRememberCookie(int $userId): void
    {
        $stmt = Database::pdo()->prepare('SELECT id, email, name FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!$user) {
            return;
        }
        $expires = time() + 60 * 86400;
        $payload = self::b64urlEncode(json_encode([
            'email' => $user['email'],
            'name' => $user['name'],
            'exp' => $expires,
        ]));
        $signature = hash_hmac('sha256', $payload, self::rememberSecret());
        self::setRememberCookie($payload . '.' . $signature, $expires);
    }

    /**
     * Restore a signed-in user from the long-lived "remember me" cookie so people
     * stay logged in after closing the browser, a session expiring or a fresh
     * serverless worker starting up.
     */
    public static function rememberLogin(): ?array
    {
        $raw = $_COOKIE['aveeno_remember'] ?? '';
        if (!is_string($raw) || strpos($raw, '.') === false) {
            return null;
        }
        [$payload, $signature] = explode('.', $raw, 2);
        $expected = hash_hmac('sha256', $payload, self::rememberSecret());
        if (!hash_equals($expected, $signature)) {
            return null;
        }
        $data = json_decode(self::b64urlDecode($payload), true);
        if (!is_array($data) || empty($data['email']) || empty($data['exp']) || (int) $data['exp'] < time()) {
            return null;
        }
        $email = strtolower(trim((string) $data['email']));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user) {
            // Fresh serverless worker with an ephemeral database: recreate a local
            // account row for this email (no password yet; the next manual login claims it).
            $name = trim((string) ($data['name'] ?? ''));
            if ($name === '') {
                $name = self::nameFromEmail($email);
            }
            try {
                $insert = $pdo->prepare('INSERT INTO users (name, email, password_hash, auth_provider, created_at) VALUES (?, ?, ?, ?, ?)');
                $insert->execute([$name, $email, '', 'email', now_iso()]);
                $userId = (int) $pdo->lastInsertId();
            } catch (Throwable $e) {
                $stmt->execute([$email]);
                $existing = $stmt->fetch();
                if (!$existing) {
                    return null;
                }
                $userId = (int) $existing['id'];
            }
        } else {
            $userId = (int) $user['id'];
        }
        self::startSession($userId);
        return self::userById($userId);
    }

    public static function logout(): void
    {
        // Clear the signed-in user but keep a fresh guest session alive so the
        // CSRF token returned to the page stays valid for the next login attempt.
        $_SESSION = [];
        self::setRememberCookie('', time() - 3600);
        if (function_exists('session_regenerate_id')) {
            @session_regenerate_id(true);
        }
    }

    public static function userById(int $id): array
    {
        $stmt = Database::pdo()->prepare('SELECT id, name, email, auth_provider, created_at FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: [];
    }

    public static function defaultProfile(): array
    {
        return [
            'skin_type' => 'combination',
            'sensitivity' => 'moderate',
            'concerns' => [],
            'allergies' => '',
            'irritation_history' => '',
            'language' => 'en',
            'is_new' => true,
        ];
    }

    public static function profile(int $userId): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM profiles WHERE user_id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return self::defaultProfile();
        }
        return [
            'skin_type' => $row['skin_type'],
            'sensitivity' => $row['sensitivity'],
            'concerns' => json_decode($row['concerns'], true) ?: [],
            'allergies' => $row['allergies'],
            'irritation_history' => $row['irritation_history'],
            'language' => I18n::valid($row['language'] ?? 'en'),
            'updated_at' => $row['updated_at'],
            'is_new' => false,
        ];
    }

    public static function saveProfile(int $userId, array $data, bool $partial = false): array
    {
        $current = self::profile($userId);
        $skinType = (string) ($data['skin_type'] ?? $current['skin_type']);
        $sensitivity = (string) ($data['sensitivity'] ?? $current['sensitivity']);
        $concerns = $data['concerns'] ?? $current['concerns'];
        $allergies = trim((string) ($data['allergies'] ?? $current['allergies']));
        $irritation = trim((string) ($data['irritation_history'] ?? $current['irritation_history']));
        $language = I18n::valid((string) ($data['language'] ?? ($current['language'] ?? 'en')));

        if (!in_array($skinType, ['normal', 'dry', 'oily', 'combination'], true)) {
            json_error('Please choose a valid skin type.', 422);
        }
        if (!in_array($sensitivity, ['low', 'moderate', 'high'], true)) {
            json_error('Please choose a sensitivity level.', 422);
        }
        if (!is_array($concerns)) {
            $concerns = [];
        }
        $clean = [];
        foreach ($concerns as $c) {
            if (is_string($c) && valid_concern($c) && !in_array($c, $clean, true)) {
                $clean[] = $c;
            }
        }
        if (mb_strlen($allergies) > 500) {
            json_error('Allergy notes must be under 500 characters.', 422);
        }
        if (mb_strlen($irritation) > 500) {
            json_error('Irritation notes must be under 500 characters.', 422);
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('INSERT INTO profiles (user_id, skin_type, sensitivity, concerns, allergies, irritation_history, language, updated_at)
            VALUES (:u, :st, :se, :c, :a, :i, :l, :t)
            ON CONFLICT(user_id) DO UPDATE SET skin_type = excluded.skin_type, sensitivity = excluded.sensitivity,
                concerns = excluded.concerns, allergies = excluded.allergies, irritation_history = excluded.irritation_history,
                language = excluded.language, updated_at = excluded.updated_at');
        $stmt->execute([
            ':u' => $userId,
            ':st' => $skinType,
            ':se' => $sensitivity,
            ':c' => json_encode($clean),
            ':a' => $allergies,
            ':i' => $irritation,
            ':l' => $language,
            ':t' => now_iso(),
        ]);
        return self::profile($userId);
    }
}
