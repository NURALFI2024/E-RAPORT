<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/rapor.php';
$user = require_role('siswa');
$pdo = db();
$assessmentSystem = app_setting('assessment_system', 'Kurikulum Merdeka');
$reportPrintHeading = app_setting('report_print_heading', 'RAPOR PESERTA DIDIK');
$reportPrintLocation = app_setting('report_print_location');
$reportPrintFooter = app_setting('report_print_footer');
$schoolProfile = $pdo->query('SELECT * FROM school_profile WHERE id = 1')->fetch();
$reportPrintDate = app_setting('report_print_date');
$reportPrintWatermark = app_setting('report_print_watermark', (string) ($schoolProfile['school_name'] ?? ''));
$statement = $pdo->prepare(
    'SELECT s.id,s.nis,s.full_name,s.class_id,c.class_name,c.grade_level
     FROM students s JOIN classes c ON c.id=s.class_id WHERE s.user_id=:user LIMIT 1'
);
$statement->execute(['user' => $user['id']]);
$student = $statement->fetch();
if (!$student) {
    http_response_code(404);
    exit('Akun siswa belum terhubung dengan data peserta didik. Hubungi operator madrasah.');
}

$statement = $pdo->prepare(
    'SELECT r.academic_period, r.generated_at, r.class_id, c.class_name AS report_class_name
     FROM report_cards r
     LEFT JOIN classes c ON c.id = r.class_id
     WHERE r.student_id = :student ORDER BY r.generated_at DESC'
);
$statement->execute(['student' => $student['id']]);
$reports = $statement->fetchAll();
$period = (string) ($_GET['period'] ?? ($reports[0]['academic_period'] ?? ''));
$report = null;
$__whileItems_0 = (
$reports
);
$__whileKeys_0 = array_keys($__whileItems_0);
$__whileIndex_0 = 0;
while ($__whileIndex_0 < count($__whileKeys_0)) {
    $__whileKey_0 = $__whileKeys_0[$__whileIndex_0];
    $availableReport = $__whileItems_0[$__whileKey_0];
    ++$__whileIndex_0;
    if ($availableReport['academic_period'] === $period) {
        $report = $availableReport;
        break;
    }
}
$grades = [];
$details = null;
$projects = [];
if ($report) {
    $statement = $pdo->prepare(
        'SELECT s.subject_code,s.subject_name,s.curriculum_group,
                g.task_score,g.midterm_score,g.final_exam_score,g.achievement_note,
                ROUND((COALESCE(g.task_score,0)+COALESCE(g.midterm_score,0)+COALESCE(g.final_exam_score,0)) /
                    NULLIF((g.task_score IS NOT NULL)+(g.midterm_score IS NOT NULL)+(g.final_exam_score IS NOT NULL),0),1) AS average_score
         FROM grades g
         JOIN teaching_assignments a ON a.id=g.assignment_id
         JOIN subjects s ON s.id=a.subject_id
         WHERE g.student_id=:student AND g.academic_period=:period
           AND g.status IN (\'validated\',\'locked\')
         ORDER BY s.curriculum_group,s.subject_name'
    );
    $statement->execute(['student' => $student['id'], 'period' => $period]);
    $grades = $statement->fetchAll();
    $statement = $pdo->prepare(
        'SELECT d.*,u.full_name AS validator FROM report_details d
         LEFT JOIN users u ON u.id=d.validated_by
         WHERE d.student_id=:student AND d.academic_period=:period'
    );
    $statement->execute(['student' => $student['id'], 'period' => $period]);
    $details = $statement->fetch();
    $statement = $pdo->prepare(
        'SELECT p.theme,p.project_name,a.achievement_note
         FROM p5_assessments a JOIN p5_projects p ON p.id=a.project_id
         WHERE a.student_id=:student AND p.academic_period=:period
         ORDER BY p.theme'
    );
    $statement->execute(['student' => $student['id'], 'period' => $period]);
    $projects = $statement->fetchAll();
}

render_header('Rapor saya', 'dashboard', $user);
?>
<?php if (!$report): ?>
    <div class="page-heading"><div><h2>Assalamu'alaikum, <?= e($student['full_name']) ?></h2><p>Selamat datang di Rapor Digital Madrasah.</p></div></div>
    <div class="stats-grid">
        <div class="stat-card"><span class="stat-label">NIS</span><strong class="stat-value" style="font-size:19px"><?= e($student['nis']) ?></strong><span class="stat-note">Nomor induk siswa</span></div>
        <div class="stat-card"><span class="stat-label">ROMBONGAN BELAJAR</span><strong class="stat-value"><?= e($student['class_name']) ?></strong><span class="stat-note">MTs · Kelas <?= (int) $student['grade_level'] ?></span></div>
        <div class="stat-card"><span class="stat-label">RAPOR TERSEDIA</span><strong class="stat-value"><?= count($reports) ?></strong><span class="stat-note">Rapor yang diterbitkan operator</span></div>
        <div class="stat-card"><span class="stat-label">STATUS</span><strong class="stat-value" style="font-size:17px">Aktif</strong><span class="stat-note">Akun siswa RDM Lite</span></div>
    </div>
    <?php if ($reports): ?>
        <section class="panel"><div class="panel-head"><div><h3>Rapor digital</h3><p>Pilih periode untuk melihat hasil belajar Anda.</p></div></div>
            <div class="table-wrap"><table><thead><tr><th>PERIODE</th><th>TANGGAL TERBIT</th><th>STATUS</th><th>AKSI</th></tr></thead><tbody>
            <?php $__whileItems_1 = (
$reports
);
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = 0;
while ($__whileIndex_1 < count($__whileKeys_1)) :
    $__whileKey_1 = $__whileKeys_1[$__whileIndex_1];
    $availableReport = $__whileItems_1[$__whileKey_1];
    ++$__whileIndex_1; ?><tr><td class="name-cell"><?= e($availableReport['academic_period']) ?></td><td><?= e(date('d M Y', strtotime($availableReport['generated_at']))) ?></td><td><span class="badge green">Terbit</span></td><td><a class="button secondary" href="index.php?period=<?= rawurlencode($availableReport['academic_period']) ?>">Lihat rapor</a></td></tr><?php endwhile; ?>
            </tbody></table></div>
        </section>
    <?php else: ?>
        <div class="notice">Rapor belum diterbitkan. Setelah nilai dan catatan wali kelas divalidasi, operator madrasah akan menerbitkan rapor di sini.</div>
    <?php endif; ?>
<?php else: ?>
    <div class="page-heading no-print">
        <div><h2>Rapor hasil belajar</h2><p>Rapor digital Anda sudah divalidasi dan diterbitkan operator.</p></div>
        <div class="toolbar" style="margin:0">
            <?php if (count($reports) > 1): ?><label>Periode<select onchange="location.href='index.php?period='+encodeURIComponent(this.value)"><?php $__whileItems_2 = (
$reports
);
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = 0;
while ($__whileIndex_2 < count($__whileKeys_2)) :
    $__whileKey_2 = $__whileKeys_2[$__whileIndex_2];
    $availableReport = $__whileItems_2[$__whileKey_2];
    ++$__whileIndex_2; ?><option value="<?= e($availableReport['academic_period']) ?>" <?= $availableReport['academic_period'] === $period ? 'selected' : '' ?>><?= e($availableReport['academic_period']) ?></option><?php endwhile; ?></select></label><?php endif; ?>
            <button type="button" class="button primary" onclick="window.print()">Cetak / Simpan PDF</button>
        </div>
    </div>
    <link rel="stylesheet" href="../assets/rapor-print.css?v=1">
    <?php rapor_render_pages($pdo, rapor_load_students($pdo, (int) ($report['class_id'] ?: $student['class_id']), $period, (int) $student['id']), (int) ($report['class_id'] ?: $student['class_id']), $period); ?>
<?php endif; ?>
<?php render_footer(); ?>
