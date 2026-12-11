<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function database_unavailable(string $logMessage): never
{
    error_log('RDM Lite database setup error: ' . $logMessage);
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Database belum siap · RDM Lite</title><body style="font:16px Segoe UI,Arial,sans-serif;background:#f7f9fb;color:#1d2939;padding:48px 20px">'
        . '<main style="max-width:620px;margin:auto;background:#fff;border:1px solid #e7ebf1;border-radius:12px;padding:32px">'
        . '<h1 style="font-size:24px">Database RDM Lite belum siap</h1>'
        . '<p>Pastikan layanan MySQL/MariaDB Envkit aktif, database <code>rdm_lite</code> sudah dibuat, dan skema database terbaru sudah diterapkan.</p>'
        . '<p>Jika konfigurasi database Anda berbeda, atur variabel <code>RDM_DB_HOST</code>, <code>RDM_DB_PORT</code>, <code>RDM_DB_NAME</code>, <code>RDM_DB_USER</code>, dan <code>RDM_DB_PASS</code>, lalu muat ulang halaman.</p>'
        . '</main></body></html>';
    exit;
}

function db(): PDO
{
    static $connection;

    if (!$connection instanceof PDO) {
        $host = getenv('RDM_DB_HOST') ?: '127.0.0.1';
        $port = getenv('RDM_DB_PORT') ?: '3306';
        $name = getenv('RDM_DB_NAME') ?: 'rdm_lite';
        $user = getenv('RDM_DB_USER') ?: 'root';
        $password = getenv('RDM_DB_PASS') ?: '';
        try {
            $connection = new PDO(
                "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                $user,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            $statement = $connection->query(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name IN (
                       'users', 'classes', 'students', 'subjects', 'extracurriculars',
                       'subject_curricula', 'class_subjects',
                       'academic_periods', 'teaching_assignments', 'grades', 'p5_projects',
                       'p5_assessments', 'report_details', 'report_cards', 'school_profile', 'app_settings',
                       'student_movements', 'activity_assignments', 'class_coordinators',
                       'extracurricular_coordinators', 'class_subject_kkm',
                       'report_level_kkm', 'teacher_profiles'
                   )"
            );
            if ((int) $statement->fetchColumn() !== 23) {
                database_unavailable('Required tables are missing; apply database.sql and the required migrations, including migrations/20261211_kokurikuler_coordinators.sql and migrations/20261212_report_features.sql.');
            }
            $studentColumns = $connection->query(
                "SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'students'
                   AND column_name IN ('nisn', 'birth_place', 'birth_date', 'photo_path')"
            );
            if ((int) $studentColumns->fetchColumn() !== 4) {
                database_unavailable('Student profile columns are missing; apply migrations/20261208_student_profiles.sql to the configured database.');
            }
            $predicateColumn = $connection->query(
                "SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'report_level_kkm'
                   AND column_name = 'predicate'"
            );
            if ((int) $predicateColumn->fetchColumn() !== 1) {
                database_unavailable('Report-level KKM predicate column is missing; apply migrations/20261213_report_level_predicate.sql to the configured database.');
            }
        } catch (PDOException $exception) {
            database_unavailable($exception->getMessage());
        }
    }

    return $connection;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_setting(string $key, string $default = ''): string
{
    $statement = db()->prepare('SELECT setting_value FROM app_settings WHERE setting_key = :setting_key');
    $statement->execute(['setting_key' => $key]);
    $value = $statement->fetchColumn();

    return $value === false ? $default : (string) $value;
}

function save_app_setting(string $key, string $value): void
{
    $statement = db()->prepare(
        'INSERT INTO app_settings (setting_key, setting_value) VALUES (:setting_key, :setting_value)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $statement->execute(['setting_key' => $key, 'setting_value' => $value]);
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(400);
        exit('Permintaan tidak valid. Muat ulang halaman dan coba kembali.');
    }
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_role(string ...$roles): array
{
    $user = current_user();
    if ($user === null) {
        redirect('../index.php');
    }
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('Anda tidak memiliki izin untuk membuka halaman ini.');
    }

    return $user;
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return $message;
}

function academic_periods(): array
{
    return db()->query(
        'SELECT period_name FROM academic_periods ORDER BY is_active DESC, id DESC'
    )->fetchAll(PDO::FETCH_COLUMN);
}
