<?php

declare(strict_types=1);
require_once __DIR__ . '/aktivitas.php';

function getConfig(): array
{
    $configFile = dirname(__DIR__) . '/config.php';
    if (!file_exists($configFile)) {
        $configFile = dirname(__DIR__) . '/config.example.php';
    }
    return require $configFile;
}

function getPdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = getConfig();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $config['db_host'],
        $config['db_port'],
        $config['db_name']
    );

    ensureSchema($config);

    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    buatTabelAktivitas($pdo);
    return $pdo;
}

function respondJson(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function requestBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

// Menyiapkan database otomatis: impor bila belum ada, sesuaikan bila masih versi lama.
function ensureSchema(array $c): void
{
    $db = new PDO("mysql:host={$c['db_host']};port={$c['db_port']};charset=utf8mb4", $c['db_user'], $c['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => true,
    ]);
    $has = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ? AND table_name = "users"');
    $has->execute([$c['db_name']]);
    if (!$has->fetchColumn()) {
        $result = $db->query(file_get_contents(dirname(__DIR__) . '/database.sql'));
        while ($result->nextRowset()) {
        }
        return;
    }
    $db->exec("USE `{$c['db_name']}`");
    $columns = static fn(string $t): array => $db->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('password_hash', $columns('users'), true)) {
        $db->exec('ALTER TABLE users CHANGE password_hash password VARCHAR(255) NOT NULL');
        $db->prepare('UPDATE users SET password = "password" WHERE email = ?')->execute(['admin@d2ftrans.test']);
    }
    $need = [
        'vehicles' => ['plate_number' => 'VARCHAR(20) NULL', 'image' => 'TEXT NULL', 'popular' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'availability' => "ENUM('available','unavailable') NOT NULL DEFAULT 'available'"],
        'reservations' => ['notes' => 'TEXT NULL', 'promo_code' => 'VARCHAR(30) NULL', 'discount' => 'DECIMAL(12,2) NOT NULL DEFAULT 0'],
        'payments' => ['receipt_code' => 'VARCHAR(32) NULL'],
    ];
    foreach ($need as $table => $list) {
        foreach (array_diff_key($list, array_flip($columns($table))) as $name => $type) {
            $db->exec("ALTER TABLE `$table` ADD COLUMN `$name` $type");
        }
    }
    $status = $db->query("SHOW COLUMNS FROM reservations LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
    if (!str_contains($status['Type'], 'waiting_approval')) {
        $db->exec("ALTER TABLE reservations MODIFY status ENUM('pending_payment','confirmed','cancelled','completed','rented','waiting_approval') NOT NULL DEFAULT 'waiting_approval'");
    }
}
