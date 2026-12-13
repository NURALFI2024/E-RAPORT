<?php
declare(strict_types=1);
require __DIR__ . '/config/database.php';
$user = current_user();
if ($user === null) {
    redirect('index.php');
}
$home = ['operator' => 'admin/index.php', 'guru' => 'guru/index.php', 'wali' => 'guru/index.php', 'siswa' => 'siswa/index.php'][$user['role']] ?? 'index.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['new_password'] ?? '');
    $statement = db()->prepare('SELECT password_hash FROM users WHERE id = :id AND is_active = 1');
    $statement->execute(['id' => $user['id']]);
    $hash = (string) $statement->fetchColumn();
    if (!password_verify($current, $hash)) {
        flash('Kata sandi saat ini salah.', 'error');
    } elseif (strlen($new) < 8 || strlen($new) > 72 || $new !== (string) ($_POST['confirm_password'] ?? '')) {
        flash('Kata sandi baru harus 8-72 karakter dan konfirmasinya sama.', 'error');
    } else {
        db()->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')
            ->execute(['hash' => password_hash($new, PASSWORD_DEFAULT), 'id' => $user['id']]);
        session_regenerate_id(true);
        flash('Kata sandi berhasil diganti.');
    }
    redirect('sandi.php');
}
$flash = take_flash();
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ganti kata sandi</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <main style="max-width:420px;margin:48px auto;padding:0 16px">
        <section class="panel">
            <div class="panel-head"><div><h3>Ganti kata sandi</h3><p><?= e($user['full_name']) ?></p></div></div>
            <?php if ($flash): ?><div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
            <form method="post" style="display:grid;gap:12px">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label>Kata sandi saat ini<input type="password" name="current_password" autocomplete="current-password" required></label>
                <label>Kata sandi baru<input type="password" name="new_password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
                <label>Ulangi kata sandi baru<input type="password" name="confirm_password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
                <button class="button primary">Simpan</button>
                <a class="button outline" href="<?= e($home) ?>">Kembali</a>
            </form>
        </section>
    </main>
</body>
</html>
