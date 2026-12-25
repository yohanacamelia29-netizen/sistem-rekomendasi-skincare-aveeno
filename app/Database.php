<?php
class Database
{
    /** @var PDO|null */
    private static $pdo = null;
    const SCHEMA_VERSION = 1;

    public static function pdo()
    {
        if (self::$pdo === null) {
            self::connect();
        }
        return self::$pdo;
    }

    private static function connect()
    {
        $dir = dirname(DB_PATH);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $fresh = !file_exists(DB_PATH);
        self::$pdo = new PDO('sqlite:' . DB_PATH, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        self::$pdo->exec('PRAGMA foreign_keys = ON');
        self::$pdo->exec('PRAGMA journal_mode = WAL');
        self::migrate();
        self::seedProducts();
    }

    private static function migrate()
    {
        $pdo = self::$pdo;
        $pdo->exec("CREATE TABLE IF NOT EXISTS meta (key TEXT PRIMARY KEY, value TEXT NOT NULL)");
        $version = $pdo->query("SELECT value FROM meta WHERE key = 'schema_version'")->fetchColumn();
        if ($version !== false && (int) $version !== self::SCHEMA_VERSION) {
            // Development upgrade path: keep user data but rebuild derived catalogue tables.
            $pdo->exec('PRAGMA foreign_keys = OFF');
            foreach (['recommendations', 'routines', 'compatibility_checks', 'analyses', 'products', 'profiles', 'users'] as $table) {
                $pdo->exec("DROP TABLE IF EXISTS $table");
            }
            $pdo->exec('PRAGMA foreign_keys = ON');
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE COLLATE NOCASE,
            password_hash TEXT NOT NULL,
            auth_provider TEXT NOT NULL DEFAULT 'email',
            created_at TEXT NOT NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS profiles (
            user_id INTEGER PRIMARY KEY,
            skin_type TEXT NOT NULL DEFAULT 'combination',
            sensitivity TEXT NOT NULL DEFAULT 'moderate',
            concerns TEXT NOT NULL DEFAULT '[]',
            allergies TEXT NOT NULL DEFAULT '',
            irritation_history TEXT NOT NULL DEFAULT '',
            language TEXT NOT NULL DEFAULT 'en',
            updated_at TEXT NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )");
        // Additive migration for databases created before the language preference existed.
        $profileCols = $pdo->query('PRAGMA table_info(profiles)')->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('language', $profileCols, true)) {
            $pdo->exec("ALTER TABLE profiles ADD COLUMN language TEXT NOT NULL DEFAULT 'en'");
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY,
            slug TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            short_name TEXT NOT NULL,
            line TEXT NOT NULL,
            category TEXT NOT NULL,
            filter_group TEXT NOT NULL,
            card_desc TEXT NOT NULL,
            description TEXT NOT NULL,
            ingredients TEXT NOT NULL,
            active_tags TEXT NOT NULL,
            role_tags TEXT NOT NULL,
            skin_fit TEXT NOT NULL,
            helps TEXT NOT NULL,
            schedule TEXT NOT NULL,
            frequency TEXT NOT NULL,
            order_step INTEGER NOT NULL,
            cautions TEXT NOT NULL,
            source_url TEXT NOT NULL,
            image TEXT NOT NULL,
            image_style TEXT NOT NULL DEFAULT '',
            image_source_url TEXT NOT NULL,
            data_verified INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS analyses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            image_file TEXT NOT NULL,
            image_mime TEXT NOT NULL DEFAULT 'image/jpeg',
            metrics TEXT NOT NULL,
            result TEXT NOT NULL,
            engine TEXT NOT NULL,
            created_at TEXT NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS recommendations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            analysis_id INTEGER NOT NULL,
            product_id INTEGER NOT NULL,
            role TEXT NOT NULL,
            match_score INTEGER NOT NULL,
            is_best INTEGER NOT NULL DEFAULT 0,
            reasons TEXT NOT NULL,
            cautions TEXT NOT NULL,
            created_at TEXT NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (analysis_id) REFERENCES analyses(id) ON DELETE CASCADE,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS routines (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            analysis_id INTEGER NOT NULL,
            payload TEXT NOT NULL,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            UNIQUE (user_id, analysis_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (analysis_id) REFERENCES analyses(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS compatibility_checks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            product_ids TEXT NOT NULL,
            status TEXT NOT NULL,
            message TEXT NOT NULL,
            reasons TEXT NOT NULL,
            cautions TEXT NOT NULL,
            score INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )");

        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_analyses_user ON analyses(user_id, id DESC)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_recs_analysis ON recommendations(analysis_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_compat_user ON compatibility_checks(user_id, id DESC)');

        $stmt = $pdo->prepare("INSERT INTO meta (key, value) VALUES ('schema_version', :v) ON CONFLICT(key) DO UPDATE SET value = excluded.value");
        $stmt->execute([':v' => (string) self::SCHEMA_VERSION]);
    }

    private static function seedProducts()
    {
        $pdo = self::$pdo;
        $products = require __DIR__ . '/product_data.php';
        $count = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
        if ($count === count($products)) {
            return;
        }
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO products
            (id, slug, name, short_name, line, category, filter_group, card_desc, description, ingredients, active_tags, role_tags,
             skin_fit, helps, schedule, frequency, order_step, cautions, source_url, image, image_style, image_source_url, data_verified, created_at)
            VALUES (:id, :slug, :name, :short_name, :line, :category, :filter_group, :card_desc, :description, :ingredients, :active_tags, :role_tags,
             :skin_fit, :helps, :schedule, :frequency, :order_step, :cautions, :source_url, :image, :image_style, :image_source_url, :data_verified, :created_at)');
        foreach ($products as $id => $p) {
            $stmt->execute([
                ':id' => $id,
                ':slug' => $p['slug'],
                ':name' => $p['name'],
                ':short_name' => $p['short_name'],
                ':line' => $p['line'],
                ':category' => $p['category'],
                ':filter_group' => $p['filter_group'],
                ':card_desc' => $p['card_desc'],
                ':description' => $p['description'],
                ':ingredients' => json_encode($p['ingredients'], JSON_UNESCAPED_UNICODE),
                ':active_tags' => json_encode($p['active_tags']),
                ':role_tags' => json_encode($p['role_tags']),
                ':skin_fit' => json_encode($p['skin_fit']),
                ':helps' => json_encode($p['helps']),
                ':schedule' => json_encode($p['schedule']),
                ':frequency' => $p['frequency'],
                ':order_step' => $p['order_step'],
                ':cautions' => json_encode($p['cautions'], JSON_UNESCAPED_UNICODE),
                ':source_url' => $p['source_url'],
                ':image' => $p['image'],
                ':image_style' => $p['image_style'],
                ':image_source_url' => $p['image_source_url'],
                ':data_verified' => 0,
                ':created_at' => gmdate('c'),
            ]);
        }
    }
}
