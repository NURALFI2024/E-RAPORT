<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
if (current_user() === null) {
    redirect('../index.php');
}
if (current_user()['role'] !== 'guru') {
    http_response_code(403);
    exit('Menu wali kelas tersedia bagi guru yang ditetapkan sebagai wali kelas.');
}
redirect('../guru/index.php?tab=homeroom');
