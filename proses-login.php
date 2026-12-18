<?php
declare(strict_types=1);
require __DIR__ . '/config/database.php';
require __DIR__ . '/includes/recaptcha.php';

if (current_user() !== null) {
    $home = [
        'operator' => 'admin/index.php',
        'guru' => 'guru/index.php',
        'wali' => 'guru/index.php',
        'siswa' => 'siswa/index.php',
    ];
    redirect($home[current_user()['role']] ?? 'index.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

verify_csrf();

$recaptchaPreference = app_setting('recaptcha_enabled', '0') === '1';
$recaptchaSecretKey = getenv('RDM_RECAPTCHA_SECRET_KEY') ?: '';
$recaptchaConfigured = (getenv('RDM_RECAPTCHA_SITE_KEY') ?: '') !== ''
    && $recaptchaSecretKey !== '';

if ($recaptchaPreference && !$recaptchaConfigured) {
    flash('Verifikasi keamanan belum tersedia. Login diblokir sampai administrator memperbaiki konfigurasi server.', 'error');
    redirect('index.php');
}

if ($recaptchaPreference && $recaptchaConfigured && !verify_google_recaptcha(
    (string) ($_POST['g-recaptcha-response'] ?? ''),
    $recaptchaSecretKey,
    (string) ($_SERVER['REMOTE_ADDR'] ?? '')
)) {
    flash('Verifikasi keamanan gagal atau belum lengkap. Coba lagi.', 'error');
    redirect('index.php');
}

$username = trim((string) ($_POST['username'] ?? ''));
$password = (string) ($_POST['password'] ?? '');
$statement = db()->prepare(
    'SELECT id, username, password_hash, role, full_name
     FROM users WHERE username = :username AND is_active = 1 LIMIT 1'
);
$statement->execute(['username' => $username]);
$account = $statement->fetch();

if (!$account || !password_verify($password, $account['password_hash'])) {
    flash('Nama pengguna atau kata sandi tidak sesuai.', 'error');
    redirect('index.php');
}

session_regenerate_id(true);
$_SESSION['user'] = [
    'id' => (int) $account['id'],
    'username' => $account['username'],
    'role' => $account['role'],
    'full_name' => $account['full_name'],
];

$home = [
    'operator' => 'admin/index.php',
    'guru' => 'guru/index.php',
    'wali' => 'guru/index.php',
    'siswa' => 'siswa/index.php',
];
redirect($home[$account['role']] ?? 'index.php');
