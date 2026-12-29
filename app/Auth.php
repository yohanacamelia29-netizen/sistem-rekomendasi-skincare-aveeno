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
        if (!password_verify($password, $user['password_hash'])) {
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
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $userId;
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }

    public static function logout(): void
    {
        // Clear the signed-in user but keep a fresh guest session alive so the
        // CSRF token returned to the page stays valid for the next login attempt.
        $_SESSION = [];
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
