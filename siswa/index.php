<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/layout.php';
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
    'SELECT s.id,s.nis,s.full_name,c.class_name,c.grade_level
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
foreach ($reports as $availableReport) {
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
            <?php foreach ($reports as $availableReport): ?><tr><td class="name-cell"><?= e($availableReport['academic_period']) ?></td><td><?= e(date('d M Y', strtotime($availableReport['generated_at']))) ?></td><td><span class="badge green">Terbit</span></td><td><a class="button secondary" href="index.php?period=<?= rawurlencode($availableReport['academic_period']) ?>">Lihat rapor</a></td></tr><?php endforeach; ?>
            </tbody></table></div>
        </section>
    <?php else: ?>
        <div class="notice">Rapor belum diterbitkan. Setelah nilai dan catatan wali kelas divalidasi, operator madrasah akan menerbitkan rapor di sini.</div>
    <?php endif; ?>
<?php else: ?>
    <div class="page-heading no-print">
        <div><h2>Rapor hasil belajar</h2><p>Rapor digital Anda sudah divalidasi dan diterbitkan operator.</p></div>
        <div class="toolbar" style="margin:0">
            <?php if (count($reports) > 1): ?><label>Periode<select onchange="location.href='index.php?period='+encodeURIComponent(this.value)"><?php foreach ($reports as $availableReport): ?><option value="<?= e($availableReport['academic_period']) ?>" <?= $availableReport['academic_period'] === $period ? 'selected' : '' ?>><?= e($availableReport['academic_period']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
            <button type="button" class="button primary" onclick="window.print()">Cetak / Simpan PDF</button>
        </div>
    </div>
    <article class="report-paper">
        <?php if ($reportPrintWatermark !== ''): ?><div class="report-watermark" aria-hidden="true"><?= e($reportPrintWatermark) ?></div><?php endif; ?>
        <header class="report-head">
            <p>MADRASAH TSANAWIYAH</p>
            <h2><?= e($schoolProfile['school_name'] ?? 'RAPOR PESERTA DIDIK') ?></h2>
            <p><?= e(implode(' · ', array_filter([
                $schoolProfile['address'] ?? '',
                $schoolProfile['district'] ?? '',
                $schoolProfile['regency'] ?? '',
                $schoolProfile['province'] ?? '',
            ])) ?: 'Alamat madrasah belum diatur') ?></p>
            <h2><?= e($reportPrintHeading) ?></h2>
            <p><?= e($assessmentSystem) ?> · Tahun Pelajaran <?= e(substr($period, 0, 9)) ?></p>
        </header>
        <div class="report-meta">
            <div><span>Nama peserta didik</span><br><b><?= e($student['full_name']) ?></b></div>
            <div><span>Nomor induk siswa</span><br><b><?= e($student['nis']) ?></b></div>
            <div><span>Rombongan belajar</span><br><b><?= e($report['report_class_name'] ?: $student['class_name']) ?></b></div>
            <div><span>Periode</span><br><b><?= e($period) ?></b></div>
        </div>
        <section class="panel">
            <div class="panel-head"><div><h3>A. Capaian hasil belajar</h3><p>Nilai asesmen dan deskripsi capaian per mata pelajaran</p></div></div>
            <div class="table-wrap"><table><thead><tr><th>NO</th><th>MATA PELAJARAN</th><th>TUGAS</th><th>PTS</th><th>PAS</th><th>NILAI AKHIR</th><th>CAPAIAN PEMBELAJARAN</th></tr></thead><tbody>
            <?php foreach ($grades as $index => $grade): ?><tr><td><?= $index + 1 ?></td><td><div class="name-cell"><?= e($grade['subject_name']) ?></div><div class="sub-cell"><?= e($grade['curriculum_group']) ?></div></td><td><?= $grade['task_score'] !== null ? e(number_format((float) $grade['task_score'], 0)) : '—' ?></td><td><?= $grade['midterm_score'] !== null ? e(number_format((float) $grade['midterm_score'], 0)) : '—' ?></td><td><?= $grade['final_exam_score'] !== null ? e(number_format((float) $grade['final_exam_score'], 0)) : '—' ?></td><td class="score"><?= $grade['average_score'] !== null ? e(number_format((float) $grade['average_score'], 1, ',', '.')) : '—' ?></td><td><?= e($grade['achievement_note'] ?: 'Capaian pembelajaran sedang berkembang.') ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
        </section>
        <?php if ($details): ?>
        <section class="panel">
            <div class="panel-head"><div><h3>B. Kehadiran dan perkembangan diri</h3><p>Ringkasan kehadiran, kegiatan, dan catatan wali kelas</p></div></div>
            <div class="report-meta">
                <div><span>Sakit</span><br><b><?= (int) $details['attendance_sick'] ?> hari</b></div>
                <div><span>Izin</span><br><b><?= (int) $details['attendance_permit'] ?> hari</b></div>
                <div><span>Tanpa keterangan</span><br><b><?= (int) $details['attendance_absent'] ?> hari</b></div>
                <div><span>Ekstrakurikuler</span><br><b><?= e($details['extracurricular'] ?: '—') ?></b></div>
            </div>
            <p><b>Perkembangan karakter</b><br><?= nl2br(e($details['character_note'] ?: 'Belum ada catatan.')) ?></p>
            <p><b>Catatan wali kelas</b><br><?= nl2br(e($details['homeroom_note'] ?: 'Belum ada catatan.')) ?></p>
        </section>
        <?php endif; ?>
        <?php if ($projects): ?>
        <section class="panel">
            <div class="panel-head"><div><h3>C. Projek Penguatan Profil Pelajar Pancasila dan Rahmatan lil Alamin</h3><p>Catatan perkembangan projek kelas</p></div></div>
            <div class="table-wrap"><table><thead><tr><th>TEMA</th><th>NAMA PROJEK</th><th>CATATAN CAPAIAN</th></tr></thead><tbody><?php foreach ($projects as $project): ?><tr><td><?= e($project['theme']) ?></td><td class="name-cell"><?= e($project['project_name']) ?></td><td><?= e($project['achievement_note']) ?></td></tr><?php endforeach; ?></tbody></table></div>
        </section>
        <?php endif; ?>
        <div class="report-meta" style="margin-top:30px"><div><span>Validasi wali kelas</span><br><b><?= e($details['validator'] ?? 'Wali kelas') ?></b></div><div><span><?= e($reportPrintLocation ?: ($schoolProfile['district'] ?? $schoolProfile['regency'] ?? '')) ?>, <?= e(date('d F Y', strtotime($reportPrintDate ?: $report['generated_at']))) ?></span><br><b>Kepala madrasah</b><br><br><b><?= e($schoolProfile['headmaster_name'] ?? '') ?: 'Belum diatur' ?></b><br><span><?= e($schoolProfile['headmaster_employee_number'] ?? '') ?></span></div><div><span>Status dokumen</span><br><b>Terbit · <?= e(date('d M Y', strtotime($report['generated_at']))) ?></b></div></div>
        <?php if ($reportPrintFooter !== ''): ?><p class="muted" style="font-size:10px"><?= e($reportPrintFooter) ?></p><?php endif; ?>
        <p class="muted" style="font-size:10px">Dokumen ini merupakan pratinjau rapor digital untuk informasi hasil belajar. Dokumen fisik resmi dapat mengikuti kebijakan madrasah.</p>
    </article>
<?php endif; ?>
<?php render_footer(); ?>
