<?php
declare(strict_types=1);

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/curriculum.php';
require_once __DIR__ . '/../includes/subjects.php';
require_once __DIR__ . '/../includes/teacher_profiles.php';
require_once __DIR__ . '/../includes/student_profiles.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/actions.php';

$user = require_role('operator');
$pdo = db();

$activeCurriculum = app_setting('active_curriculum', 'Kurikulum Merdeka');
if (!in_array($activeCurriculum, curriculum_options(), true)) {
    $activeCurriculum = 'Kurikulum Merdeka';
}

$tab = (string) ($_GET['tab'] ?? 'dashboard');
$validTabs = [
    'dashboard', 'profile', 'students', 'student-promotion', 'student-transfer', 'student-history', 'student-alumni',
    'staff', 'teaching', 'classes', 'subjects', 'lembaga-settings', 'activities', 'reports',
    'report-extracurricular', 'report-send', 'report-kkm', 'report-settings', 'report-average', 'report-status',
    'report-print', 'accounts',
];
if (!in_array($tab, $validTabs, true)) {
    $tab = 'dashboard';
}

handle_admin_post($pdo, $user, $tab, $validTabs, $activeCurriculum);
require __DIR__ . '/data.php';

$titleMap = [
    'dashboard' => 'Dashboard',
    'profile' => 'Profil Madrasah',
    'students' => 'Siswa',
    'student-promotion' => 'Naik Kelas',
    'student-transfer' => 'Pindah Kelas',
    'student-history' => 'Riwayat Siswa',
    'student-alumni' => 'Data Alumni',
    'staff' => 'Data Guru',
    'teaching' => 'Mengajar',
    'classes' => 'Kelas',
    'subjects' => 'Mata Pelajaran',
    'lembaga-settings' => 'Pengaturan Lembaga',
    'activities' => 'Kokurikuler',
    'reports' => 'Kirim Nilai',
    'report-extracurricular' => 'Ekstrakurikuler',
    'report-send' => 'Kirim Nilai',
    'report-kkm' => 'Nilai KKM',
    'report-settings' => 'Pengaturan Cetak',
    'report-average' => 'Rata-rata Rapor',
    'report-status' => 'Status Nilai',
    'report-print' => 'Cetak Rapor',
    'accounts' => 'Admin Aplikasi',
];

render_header($titleMap[$tab], $tab, $user);

$view = match ($tab) {
    'student-promotion', 'student-transfer' => 'movement',
    'student-history' => 'history',
    'student-alumni' => 'alumni',
    'report-send', 'reports' => 'reports',
    default => $tab,
};
require __DIR__ . '/views/' . $view . '.php';

require __DIR__ . '/scripts.php';
render_footer();