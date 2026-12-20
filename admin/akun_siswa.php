<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/layout.php';
$user = require_role('operator');
$pdo = db();
$classes = $pdo->query('SELECT id, class_name FROM classes ORDER BY grade_level, class_name')->fetchAll();
$classId = (int) ($_REQUEST['class_id'] ?? ($classes[0]['id'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    // Tanpa huruf/angka yang mirip (0/O, 1/l) agar mudah diketik siswa.
    $makePassword = static function (): string {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $password = '';
        for ($i = 0; $i < 8; $i++) {
            $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $password;
    };
    $resetId = (int) ($_POST['reset_student_id'] ?? 0);
    $statement = $pdo->prepare(
        'SELECT s.id, s.nis, s.full_name, s.user_id FROM students s
         WHERE s.class_id = :class_id AND s.status = \'active\' ORDER BY s.full_name'
    );
    $statement->execute(['class_id' => $classId]);
    $created = [];
    $skipped = [];
    $__whileItems_0 = (
$statement->fetchAll()
    );
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = 0;
    while ($__whileIndex_0 < count($__whileKeys_0)) {
        $__whileKey_0 = $__whileKeys_0[$__whileIndex_0];
        $student = $__whileItems_0[$__whileKey_0];
        ++$__whileIndex_0;
        $password = $makePassword();
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($resetId > 0) {
            if ((int) $student['id'] === $resetId && $student['user_id']) {
                $pdo->prepare('UPDATE users SET password_hash = :hash, is_active = 1 WHERE id = :id AND role = \'siswa\'')
                    ->execute(['hash' => $hash, 'id' => $student['user_id']]);
                $name = $pdo->prepare('SELECT username FROM users WHERE id = :id');
                $name->execute(['id' => $student['user_id']]);
                $created[] = [$student['full_name'], (string) $name->fetchColumn(), $password];
            }
            continue;
        }
        if ($student['user_id']) {
            continue;
        }
        try {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO users (username, password_hash, role, full_name) VALUES (:username, :hash, \'siswa\', :name)')
                ->execute(['username' => $student['nis'], 'hash' => $hash, 'name' => $student['full_name']]);
            $pdo->prepare('UPDATE students SET user_id = :user_id WHERE id = :id')
                ->execute(['user_id' => (int) $pdo->lastInsertId(), 'id' => $student['id']]);
            $pdo->commit();
            $created[] = [$student['full_name'], $student['nis'], $password];
        } catch (PDOException $exception) {
            $pdo->rollBack();
            $skipped[] = $student['full_name'];
        }
    }
    // Sandi hanya ditampilkan sekali, tidak disimpan dalam bentuk teks.
    $_SESSION['new_accounts'] = $created;
    flash(count($created) . ' akun diproses.' . ($skipped ? ' Gagal (username sudah dipakai): ' . implode(', ', $skipped) : ''), $skipped ? 'error' : 'success');
    redirect('akun_siswa.php?class_id=' . $classId);
}

$newAccounts = $_SESSION['new_accounts'] ?? [];
unset($_SESSION['new_accounts']);
$statement = $pdo->prepare(
    'SELECT s.id, s.nis, s.full_name, u.username FROM students s LEFT JOIN users u ON u.id = s.user_id
     WHERE s.class_id = :class_id AND s.status = \'active\' ORDER BY s.full_name'
);
$statement->execute(['class_id' => $classId]);
$students = $statement->fetchAll();
render_header('Akun siswa', 'akun-siswa', $user);
?>
<div class="page-heading"><div><h2>Akun siswa</h2><p>Buat akun login siswa per kelas. Nama pengguna memakai NIS.</p></div></div>
<?php if ($newAccounts): ?>
    <section class="panel"><div class="panel-head"><div><h3>Catat atau cetak sekarang</h3><p>Kata sandi ini hanya tampil satu kali.</p></div><button type="button" class="button outline no-print" onclick="window.print()">Cetak</button></div>
        <div class="table-wrap"><table><thead><tr><th>NAMA</th><th>NAMA PENGGUNA</th><th>KATA SANDI</th></tr></thead><tbody>
        <?php $__whileItems_1 = (
$newAccounts
);
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = 0;
while ($__whileIndex_1 < count($__whileKeys_1)) :
    $__whileKey_1 = $__whileKeys_1[$__whileIndex_1];
    [$name, $username, $password] = $__whileItems_1[$__whileKey_1];
    ++$__whileIndex_1; ?><tr><td><?= e($name) ?></td><td><?= e($username) ?></td><td><b><?= e($password) ?></b></td></tr><?php endwhile; ?>
        </tbody></table></div>
    </section>
<?php endif; ?>
<section class="panel no-print">
    <form method="get" class="toolbar"><label>Kelas<select name="class_id" onchange="this.form.submit()"><?php $__whileItems_2 = (
$classes
);
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = 0;
while ($__whileIndex_2 < count($__whileKeys_2)) :
    $__whileKey_2 = $__whileKeys_2[$__whileIndex_2];
    $class = $__whileItems_2[$__whileKey_2];
    ++$__whileIndex_2; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label></form>
    <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="class_id" value="<?= $classId ?>">
        <div class="table-wrap"><table><thead><tr><th>NIS</th><th>NAMA</th><th>AKUN</th><th>AKSI</th></tr></thead><tbody>
        <?php $__whileItems_3 = (
$students
);
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = 0;
while ($__whileIndex_3 < count($__whileKeys_3)) :
    $__whileKey_3 = $__whileKeys_3[$__whileIndex_3];
    $student = $__whileItems_3[$__whileKey_3];
    ++$__whileIndex_3; ?><tr><td><?= e($student['nis']) ?></td><td class="name-cell"><?= e($student['full_name']) ?></td>
            <td><span class="badge <?= $student['username'] ? 'green' : 'amber' ?>"><?= $student['username'] ? e($student['username']) : 'Belum ada' ?></span></td>
            <td><?php if ($student['username']): ?><button class="button secondary" name="reset_student_id" value="<?= (int) $student['id'] ?>" onclick="return confirm('Atur ulang kata sandi siswa ini?')">Atur ulang sandi</button><?php endif; ?></td></tr><?php endwhile; ?>
        <?php if (!$students): ?><tr><td colspan="4" class="empty-state">Belum ada siswa aktif di kelas ini.</td></tr><?php endif; ?>
        </tbody></table></div>
        <div class="form-actions"><button class="button primary" <?= $students ? '' : 'disabled' ?>>Buat akun untuk yang belum punya</button></div>
    </form>
</section>
<?php render_footer(); ?>
