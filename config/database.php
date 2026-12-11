<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function db(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = getenv('RDM_DB_HOST') ?: '127.0.0.1';
    $port = (int) (getenv('RDM_DB_PORT') ?: 3306);
    $database = getenv('RDM_DB_NAME') ?: 'rdm_lite';
    $username = getenv('RDM_DB_USER') ?: 'root';
    $password = getenv('RDM_DB_PASSWORD') ?: '';

    $connection = new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    return $connection;
}

function current_user(): ?array
{
    $user = $_SESSION['user'] ?? null;
    return is_array($user) ? $user : null;
}

function app_setting(string $key, string $default = ''): string
{
    try {
        $statement = db()->prepare('SELECT setting_value FROM app_settings WHERE setting_key = :setting_key LIMIT 1');
        $statement->execute(['setting_key' => $key]);
        $value = $statement->fetchColumn();
    } catch (PDOException $exception) {
        if ($exception->getCode() !== '42S02') {
            throw $exception;
        }
        $value = false;
    }

    return $value === false ? $default : (string) $value;
}

function academic_periods(): array
{
    $statement = db()->query(
        'SELECT period_name FROM academic_periods
         ORDER BY is_active DESC, id DESC'
    );

    return array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals(csrf_token(), $submittedToken)) {
        http_response_code(403);
        exit('Token keamanan tidak valid. Muat ulang halaman dan coba lagi.');
    }
}

function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
