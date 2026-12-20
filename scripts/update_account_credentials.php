<?php
declare(strict_types=1);

require __DIR__ . '/../config/database.php';

$pdo = db();
$accounts = $pdo->query(
    'SELECT id, username, role, full_name
     FROM users WHERE role IN (\'guru\', \'siswa\')
     ORDER BY id'
)->fetchAll();

if ($accounts === []) {
    echo "Tidak ada akun guru atau siswa yang diperbarui.\n";
    exit;
}

$targetIds = [];
$usedUsernames = [];
$allAccounts = $pdo->query('SELECT id, username FROM users')->fetchAll();

while ($account = array_shift($accounts)) {
    $targetIds[(int) $account['id']] = true;
}

$__whileItems_0 = (
$allAccounts
);
$__whileKeys_0 = array_keys($__whileItems_0);
$__whileIndex_0 = 0;
while ($__whileIndex_0 < count($__whileKeys_0)) {
    $__whileKey_0 = $__whileKeys_0[$__whileIndex_0];
    $account = $__whileItems_0[$__whileKey_0];
    ++$__whileIndex_0;
    if (!isset($targetIds[(int) $account['id']])) {
        $usedUsernames[mb_strtolower((string) $account['username'])] = true;
    }
}

$statement = $pdo->query(
    'SELECT id, username, role, full_name
     FROM users WHERE role IN (\'guru\', \'siswa\')
     ORDER BY id'
);
$accounts = $statement->fetchAll();

$nameWithoutTitle = static function (string $fullName): string {
    $name = trim(explode(',', $fullName, 2)[0]);

    return $name !== '' ? $name : trim($fullName);
};

$uniqueUsername = static function (string $base, array &$used): string {
    $base = trim($base);
    $base = $base !== '' ? $base : 'akun';
    $candidate = $base;
    $number = 2;

    while (isset($used[mb_strtolower($candidate)])) {
        $suffix = '_' . $number;
        $candidate = substr($base, 0, 40 - strlen($suffix)) . $suffix;
        $number++;
    }

    $used[mb_strtolower($candidate)] = true;
    return $candidate;
};

$pdo->beginTransaction();
try {
    $temporaryStatement = $pdo->prepare(
        'UPDATE users SET username = :username WHERE id = :id'
    );
    $updateStatement = $pdo->prepare(
        'UPDATE users SET username = :username, password_hash = :password_hash
         WHERE id = :id'
    );

    $__whileItems_1 = (
$accounts
    );
    $__whileKeys_1 = array_keys($__whileItems_1);
    $__whileIndex_1 = 0;
    while ($__whileIndex_1 < count($__whileKeys_1)) {
        $__whileKey_1 = $__whileKeys_1[$__whileIndex_1];
        $account = $__whileItems_1[$__whileKey_1];
        ++$__whileIndex_1;
        $temporaryUsername = '__tmp_' . bin2hex(random_bytes(8)) . '_' . (int) $account['id'];
        $temporaryStatement->execute([
            'username' => $temporaryUsername,
            'id' => (int) $account['id'],
        ]);
    }

    $updatedCount = 0;
    $__whileItems_2 = (
$accounts
    );
    $__whileKeys_2 = array_keys($__whileItems_2);
    $__whileIndex_2 = 0;
    while ($__whileIndex_2 < count($__whileKeys_2)) {
        $__whileKey_2 = $__whileKeys_2[$__whileIndex_2];
        $account = $__whileItems_2[$__whileKey_2];
        ++$__whileIndex_2;
        $fullName = trim((string) $account['full_name']);
        $name = $nameWithoutTitle($fullName);
        if ($name === '') {
            throw new RuntimeException('Nama akun guru/siswa tidak boleh kosong.');
        }

        $username = $uniqueUsername($name, $usedUsernames);
        $updateStatement->execute([
            'username' => $username,
            'password_hash' => password_hash($name, PASSWORD_DEFAULT),
            'id' => (int) $account['id'],
        ]);
        $updatedCount++;
    }

    $pdo->commit();
    echo "Berhasil memperbarui {$updatedCount} akun guru/siswa.\n";
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}
