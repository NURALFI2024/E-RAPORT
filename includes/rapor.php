<?php
declare(strict_types=1);

require_once __DIR__ . '/subjects.php';

/** Data rapor terbit satu kelas/periode (opsional satu siswa) beserta nilai tervalidasi. */
function rapor_load_students(PDO $pdo, int $classId, string $period, ?int $studentId = null): array
{
    $statement = $pdo->prepare(
        'SELECT r.student_id, r.generated_at, s.nis, s.nisn, s.full_name,
                c.class_name, c.grade_level, homeroom.full_name AS homeroom_name,
                d.attendance_sick, d.attendance_permit, d.attendance_absent, d.extracurricular,
                d.character_note, d.homeroom_note
         FROM report_cards r
         JOIN students s ON s.id = r.student_id
         JOIN classes c ON c.id = COALESCE(r.class_id, s.class_id)
         LEFT JOIN users homeroom ON homeroom.id = c.homeroom_id
         LEFT JOIN report_details d ON d.student_id = s.id AND d.academic_period = :detail_period
         WHERE COALESCE(r.class_id, s.class_id) = :class_id AND r.academic_period = :report_period
           AND (:only_student = 0 OR s.id = :student_filter)
         ORDER BY s.full_name'
    );
    $statement->execute([
        'detail_period' => $period, 'class_id' => $classId, 'report_period' => $period,
        'only_student' => $studentId === null ? 0 : 1, 'student_filter' => $studentId ?? 0,
    ]);
    $students = $statement->fetchAll();
    $gradeStatement = $pdo->prepare(
        'SELECT sub.subject_name, sub.curriculum_group, sub.sort_order, g.task_score, g.midterm_score,
                g.final_exam_score, g.achievement_note,
                ROUND((COALESCE(g.task_score, 0) + COALESCE(g.midterm_score, 0) + COALESCE(g.final_exam_score, 0)) /
                    NULLIF((g.task_score IS NOT NULL) + (g.midterm_score IS NOT NULL) + (g.final_exam_score IS NOT NULL), 0), 1) AS average_score
         FROM grades g
         JOIN teaching_assignments a ON a.id = g.assignment_id
         JOIN subjects sub ON sub.id = a.subject_id
         WHERE g.student_id = :student_id AND g.academic_period = :grade_period
           AND g.status IN (\'validated\', \'locked\')
         ORDER BY sub.curriculum_group, sub.sort_order, sub.subject_name'
    );
    $__whileKeys_0 = array_keys($students);
    $__whileIndex_0 = 0;
    while ($__whileIndex_0 < count($__whileKeys_0)) {
        $__whileKey_0 = $__whileKeys_0[$__whileIndex_0];
        $student =& $students[$__whileKey_0];
        ++$__whileIndex_0;
        $gradeStatement->execute(['student_id' => $student['student_id'], 'grade_period' => $period]);
        $student['grades'] = $gradeStatement->fetchAll();
    }
    unset($student);

    return $students;
}

/** Menampilkan halaman rapor (2 halaman A4 per siswa) sesuai format RDM. */
function rapor_render_pages(PDO $pdo, array $pagesToPrint, int $classId, string $period): void
{
    $schoolProfile = $pdo->query('SELECT * FROM school_profile WHERE id = 1')->fetch();
    $movementStatement = $pdo->prepare(
        'SELECT m.movement_type, destination.class_name AS destination_class
         FROM student_movements m
         LEFT JOIN classes destination ON destination.id = m.to_class_id
         WHERE m.student_id = :student_id AND m.academic_period = :period
           AND m.movement_type IN (\'promotion\', \'graduation\')
         ORDER BY m.created_at DESC, m.id DESC LIMIT 1'
    );
    $graduationCheck = $pdo->prepare(
        'SELECT COUNT(*) FROM student_movements
         WHERE from_class_id = :class_id AND academic_period = :period AND movement_type = \'graduation\''
    );
    $graduationCheck->execute(['class_id' => $classId, 'period' => $period]);
    $graduationProcessed = (int) $graduationCheck->fetchColumn() > 0;
    $printLocation = app_setting('report_print_location');
    $printFooter = app_setting('report_print_footer');
    $printDate = app_setting('report_print_date');
    $printWatermark = app_setting('report_print_watermark');
    $periodParts = explode(' - ', $period, 2);
    $reportSchoolYear = $periodParts[0] ?? $period;
    $reportSemester = $periodParts[1] ?? '';
    $schoolAdministrativeAddress = implode(', ', array_filter([
        $schoolProfile['district'] !== '' ? 'Kecamatan ' . $schoolProfile['district'] : '',
        $schoolProfile['regency'] !== '' ? 'Kabupaten ' . $schoolProfile['regency'] : '',
    ]));
    if ($schoolProfile['province'] !== '') {
        $schoolAdministrativeAddress .= ($schoolAdministrativeAddress !== '' ? ' - ' : '') . $schoolProfile['province'];
    }
    $indonesianMonths = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    ?>
    <?php $__whileItems_1 = (
$pagesToPrint
);
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = 0;
while ($__whileIndex_1 < count($__whileKeys_1)) :
    $__whileKey_1 = $__whileKeys_1[$__whileIndex_1];
    $printStudent = $__whileItems_1[$__whileKey_1];
    ++$__whileIndex_1; ?>
        <?php
        // Kelompok PAI selalu di urutan pertama: Al Qur'an Hadis, Akidah Akhlak, Fikih, SKI.
        $religiousGrades = [];
        $otherGrades = [];
        $reportTotalScore = 0;
        $__whileItems_2 = (
$printStudent['grades']
        );
        $__whileKeys_2 = array_keys($__whileItems_2);
        $__whileIndex_2 = 0;
        while ($__whileIndex_2 < count($__whileKeys_2)) {
            $__whileKey_2 = $__whileKeys_2[$__whileIndex_2];
            $grade = $__whileItems_2[$__whileKey_2];
            ++$__whileIndex_2;
            if ($grade['average_score'] !== null) {
                $reportTotalScore += (int) round((float) $grade['average_score']);
            }
            if (subject_parent_group((string) $grade['subject_name']) === 'Agama') {
                $religiousGrades[] = $grade;
            } else {
                $otherGrades[] = $grade;
            }
        }
        $religiousRank = static function (string $name): int {
            $__whileItems_3 = (
['/qur/i', '/a(k|q)idah/i', '/fi(k|q)/i', '/sejarah|ski/i']
            );
            $__whileKeys_3 = array_keys($__whileItems_3);
            $__whileIndex_3 = 0;
            while ($__whileIndex_3 < count($__whileKeys_3)) {
                $__whileKey_3 = $__whileKeys_3[$__whileIndex_3];
                $rank = $__whileKey_3;
                $pattern = $__whileItems_3[$rank];
                ++$__whileIndex_3;
                if (preg_match($pattern, $name)) {
                    return $rank;
                }
            }
            return 9;
        };
        usort($religiousGrades, static function (array $left, array $right) use ($religiousRank): int {
            return $religiousRank((string) $left['subject_name']) <=> $religiousRank((string) $right['subject_name']);
        });

        // Format isian: "Banjari:Sangat Baik, Futsal:Baik"
        $activityRows = [];
        $__whileItems_4 = (
preg_split('/[;,\r\n]+/', (string) ($printStudent['extracurricular'] ?? ''))
        );
        $__whileKeys_4 = array_keys($__whileItems_4);
        $__whileIndex_4 = 0;
        while ($__whileIndex_4 < count($__whileKeys_4)) {
            $__whileKey_4 = $__whileKeys_4[$__whileIndex_4];
            $item = $__whileItems_4[$__whileKey_4];
            ++$__whileIndex_4;
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            $activityName = $item;
            $predicate = '';
            $description = '';
            if (preg_match('/^(.+?)\s*[:=(]\s*(sangat baik|baik|cukup|kurang)\s*\)?$/i', $item, $match)) {
                $activityName = trim($match[1]);
                $predicate = ucwords(strtolower($match[2]));
                $prefix = ['Sangat Baik' => 'Sangat aktif', 'Baik' => 'Aktif', 'Cukup' => 'Cukup aktif', 'Kurang' => 'Kurang aktif'][$predicate];
                $description = $prefix . ' dalam kegiatan ' . $activityName;
            }
            $activityRows[] = [$activityName, $predicate, $description];
        }
        if ($activityRows === []) {
            $activityRows[] = ['', '', ''];
        }

        $gradeLevel = (int) $printStudent['grade_level'];
        $isEvenSemester = strcasecmp(trim($reportSemester), 'Genap') === 0;
        $movementStatement->execute(['student_id' => $printStudent['student_id'], 'period' => $period]);
        $reportMovement = $movementStatement->fetch() ?: null;
        $resultTitle = $gradeLevel === 9 ? 'Keterangan Kelulusan' : 'Keterangan Kenaikan Kelas';
        $resultLabel = '';
        if (($reportMovement['movement_type'] ?? '') === 'graduation') {
            $resultLabel = 'LULUS';
        } elseif (($reportMovement['movement_type'] ?? '') === 'promotion') {
            $resultLabel = 'Naik ke ' . ($reportMovement['destination_class'] ?: 'kelas berikutnya');
        } elseif ($gradeLevel === 9 && $graduationProcessed) {
            $resultLabel = 'TIDAK LULUS';
        }

        $signedAt = strtotime($printDate ?: $printStudent['generated_at']);
        $signedDate = date('j', $signedAt) . ' ' . $indonesianMonths[(int) date('n', $signedAt)] . ' ' . date('Y', $signedAt);
        $signedPlace = $printLocation ?: ($schoolProfile['district'] ?: $schoolProfile['regency']);
        $pageLabel = $printStudent['class_name'] . '. _ ' . $printStudent['full_name'] . ' _ ' . ($printStudent['nisn'] ?: $printStudent['nis']);
        $qrText = implode(' | ', [$schoolProfile['school_name'], $printStudent['full_name'], $printStudent['nisn'] ?: $printStudent['nis'], $printStudent['class_name'], $period]);
        ?>
        <article class="rapor-page">
            <img class="rapor-seal" src="../assets/logo-kemenag.png" alt="">
            <?php if ($printWatermark !== ''): ?><div class="rapor-watermark-text" aria-hidden="true"><?= e($printWatermark) ?></div><?php endif; ?>
            <header class="rapor-kop">
                <img src="../assets/logo-kemenag.png" alt="Logo Kementerian Agama">
                <p class="rapor-ministry">KEMENTERIAN AGAMA REPUBLIK INDONESIA</p>
                <p class="rapor-school"><?= e($schoolProfile['school_name']) ?></p>
                <p class="rapor-address"><?= e($schoolProfile['address']) ?></p>
                <p class="rapor-address"><?= e($schoolAdministrativeAddress) ?></p>
            </header>
            <div class="rapor-identity">
                <dl>
                    <dt>NAMA</dt><dd><?= e($printStudent['full_name']) ?></dd>
                    <dt>NIS/NISN</dt><dd><?= e($printStudent['nis']) ?> / <?= e($printStudent['nisn'] ?: '-') ?></dd>
                    <dt>Madrasah</dt><dd><?= e($schoolProfile['school_name']) ?></dd>
                    <dt>Alamat</dt><dd><?= e($schoolProfile['address']) ?></dd>
                </dl>
                <dl>
                    <dt>Kelas</dt><dd><?= e($printStudent['class_name']) ?></dd>
                    <dt>Fase</dt><dd><?= $gradeLevel >= 7 && $gradeLevel <= 9 ? 'D' : '-' ?></dd>
                    <dt>Semester</dt><dd><?= e($reportSemester) ?></dd>
                    <dt>Tahun Ajaran</dt><dd><?= e($reportSchoolYear) ?></dd>
                </dl>
            </div>
            <h1 class="rapor-title">CAPAIAN HASIL BELAJAR</h1>
            <table class="rapor-table rapor-grades">
                <colgroup><col style="width:16pt"><col style="width:128pt"><col style="width:52pt"><col></colgroup>
                <thead><tr><th colspan="2">Mata Pelajaran</th><th>Nilai Akhir</th><th>Capaian Kompetensi</th></tr></thead>
                <tbody>
                <?php $subjectNumber = 0; ?>
                <?php if ($religiousGrades !== []): $subjectNumber = 1; ?>
                    <tr><td class="rapor-number" rowspan="<?= count($religiousGrades) + 1 ?>">1</td><td>Pendidikan Agama Islam</td><td></td><td></td></tr>
                    <?php $__whileItems_5 = (
$religiousGrades
);
$__whileKeys_5 = array_keys($__whileItems_5);
$__whileIndex_5 = 0;
while ($__whileIndex_5 < count($__whileKeys_5)) :
    $__whileKey_5 = $__whileKeys_5[$__whileIndex_5];
    $index = $__whileKey_5;
    $grade = $__whileItems_5[$index];
    ++$__whileIndex_5; ?>
                        <tr><td><?= chr(65 + $index) ?>. <?= e($grade['subject_name']) ?></td><td class="rapor-score"><?= $grade['average_score'] !== null ? (int) round((float) $grade['average_score']) : '' ?></td><td class="rapor-competency" dir="auto"><?= e($grade['achievement_note']) ?></td></tr>
                    <?php endwhile; ?>
                <?php endif; ?>
                <?php $__whileItems_6 = (
$otherGrades
);
$__whileKeys_6 = array_keys($__whileItems_6);
$__whileIndex_6 = 0;
while ($__whileIndex_6 < count($__whileKeys_6)) :
    $__whileKey_6 = $__whileKeys_6[$__whileIndex_6];
    $grade = $__whileItems_6[$__whileKey_6];
    ++$__whileIndex_6; ?>
                    <tr><td class="rapor-number"><?= ++$subjectNumber ?></td><td><?= e($grade['subject_name']) ?></td><td class="rapor-score"><?= $grade['average_score'] !== null ? (int) round((float) $grade['average_score']) : '' ?></td><td class="rapor-competency"><?= e($grade['achievement_note']) ?></td></tr>
                <?php endwhile; ?>
                    <tr class="rapor-total"><td colspan="2">Jumlah</td><td class="rapor-score"><?= $reportTotalScore ?></td><td></td></tr>
                </tbody>
            </table>
            <footer class="rapor-footer"><span><?= e($pageLabel) ?></span><span>Halaman 1</span></footer>
        </article>
        <article class="rapor-page">
            <img class="rapor-seal" src="../assets/logo-kemenag.png" alt="">
            <?php if ($printWatermark !== ''): ?><div class="rapor-watermark-text" aria-hidden="true"><?= e($printWatermark) ?></div><?php endif; ?>
            <h2 class="rapor-section">Ekstrakurikuler</h2>
            <table class="rapor-table rapor-activities">
                <colgroup><col style="width:27pt"><col style="width:156pt"><col style="width:81pt"><col></colgroup>
                <thead><tr><th>No</th><th>Kegiatan Ekstrakurikuler</th><th>Nilai</th><th>Keterangan</th></tr></thead>
                <tbody>
                <?php $__whileItems_7 = (
$activityRows
);
$__whileKeys_7 = array_keys($__whileItems_7);
$__whileIndex_7 = 0;
while ($__whileIndex_7 < count($__whileKeys_7)) :
    $__whileKey_7 = $__whileKeys_7[$__whileIndex_7];
    $index = $__whileKey_7;
    [$activityName, $predicate, $description] = $__whileItems_7[$index];
    ++$__whileIndex_7; ?>
                    <tr><th><?= $index + 1 ?></th><td class="rapor-bold"><?= e($activityName) ?></td><td class="rapor-center"><?= e($predicate) ?></td><td><?= e($description) ?></td></tr>
                <?php endwhile; ?>
                </tbody>
            </table>
            <h2 class="rapor-section">Prestasi</h2>
            <table class="rapor-table">
                <colgroup><col style="width:30pt"><col style="width:156pt"><col></colgroup>
                <thead><tr><th>No</th><th>Jenis Prestasi</th><th>Keterangan</th></tr></thead>
                <tbody><?php for ($number = 1; $number <= 3; $number++): ?><tr><th><?= $number ?></th><td></td><td></td></tr><?php endfor; ?></tbody>
            </table>
            <h2 class="rapor-section">Ketidakhadiran</h2>
            <table class="rapor-table rapor-attendance">
                <colgroup><col style="width:183pt"><col style="width:82pt"><col></colgroup>
                <tbody>
                    <tr><td class="rapor-bold">Sakit</td><td class="rapor-center"><?= (int) ($printStudent['attendance_sick'] ?? 0) ?></td><td>Hari</td></tr>
                    <tr><td class="rapor-bold">Izin</td><td class="rapor-center"><?= (int) ($printStudent['attendance_permit'] ?? 0) ?></td><td>Hari</td></tr>
                    <tr><td class="rapor-bold">Alpa</td><td class="rapor-center"><?= (int) ($printStudent['attendance_absent'] ?? 0) ?></td><td>Hari</td></tr>
                </tbody>
            </table>
            <h2 class="rapor-section">Catatan Wali Kelas</h2>
            <div class="rapor-box">
                <?php if (trim((string) ($printStudent['character_note'] ?? '')) !== ''): ?><p><?= nl2br(e($printStudent['character_note'])) ?></p><?php endif; ?>
                <?php if (trim((string) ($printStudent['homeroom_note'] ?? '')) !== ''): ?><p><?= nl2br(e($printStudent['homeroom_note'])) ?></p><?php endif; ?>
            </div>
            <h2 class="rapor-section">Tanggapan Orang Tua/Wali</h2>
            <div class="rapor-box rapor-box-parent"></div>
            <?php if ($isEvenSemester): ?><div class="rapor-result"><?= e($resultTitle) ?>:<b><?= e($resultLabel) ?></b></div><?php endif; ?>
            <div class="rapor-signatures">
                <div class="rapor-sign-parent">Orang Tua/Wali<span></span></div>
                <div class="rapor-sign-homeroom"><?= e(implode(', ', array_filter([$signedPlace, $signedDate]))) ?><br>Wali Kelas<br><b><?= e($printStudent['homeroom_name'] ?: '') ?></b>NIP.</div>
                <div class="rapor-qr" data-qr="<?= e($qrText) ?>"><img src="../assets/logo-kemenag.png" alt=""></div>
                <div class="rapor-sign-head">Mengetahui<br>Kepala Madrasah<br><b><?= e($schoolProfile['headmaster_name']) ?></b>NIP. <?= e($schoolProfile['headmaster_employee_number']) ?></div>
            </div>
            <?php if ($printFooter !== ''): ?><p class="rapor-note"><?= e($printFooter) ?></p><?php endif; ?>
            <footer class="rapor-footer"><span><?= e($pageLabel) ?></span><span>Halaman 2</span></footer>
        </article>
    <?php endwhile; ?>
    <?php if ($pagesToPrint !== []): ?>
        <script src="../assets/qrcode.js"></script>
        <script>
            qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];
            document.querySelectorAll('[data-qr]').forEach(function (box) {
                var code = qrcode(0, 'H');
                code.addData(box.getAttribute('data-qr'));
                code.make();
                box.insertAdjacentHTML('afterbegin', code.createSvgTag({scalable: true, margin: 0}));
            });
        </script>
    <?php endif; ?>
<?php
}
