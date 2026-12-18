<?php
declare(strict_types=1);

function handle_guru_post(PDO $pdo, array $user, array $periods, array $homerooms): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_grades') {
        $assignmentId = (int) ($_POST['assignment_id'] ?? 0);
        $period = trim((string) ($_POST['academic_period'] ?? ''));
        if (!in_array($period, $periods, true)) {
            flash('Periode akademik tidak valid.', 'error');
            redirect('index.php?tab=grades');
        }
        $statement = $pdo->prepare(
            'SELECT a.id FROM teaching_assignments a
             WHERE a.id = :assignment AND a.teacher_id = :teacher'
        );
        $statement->execute(['assignment' => $assignmentId, 'teacher' => $user['id']]);
        if (!$statement->fetchColumn()) {
            http_response_code(403);
            exit('Penugasan ini bukan milik akun Anda.');
        }
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM report_cards r
             JOIN students s ON s.id = r.student_id
             JOIN teaching_assignments a ON a.class_id = s.class_id
             WHERE a.id = :assignment AND r.academic_period = :period'
        );
        $statement->execute(['assignment' => $assignmentId, 'period' => $period]);
        if ((int) $statement->fetchColumn() > 0) {
            flash('Rapor periode ini sudah diterbitkan dan dikunci operator.', 'error');
            redirect('index.php?tab=grades&assignment_id=' . $assignmentId . '&period=' . rawurlencode($period));
        }

        $students = $_POST['students'] ?? [];
        if (!is_array($students) || $students === []) {
            flash('Format data nilai tidak valid.', 'error');
            redirect('index.php?tab=grades');
        }
        $studentStatement = $pdo->prepare(
            'SELECT s.id FROM students s JOIN teaching_assignments a ON a.class_id = s.class_id
             WHERE s.id = :student AND a.id = :assignment AND a.teacher_id = :teacher'
        );
        $saveStatement = $pdo->prepare(
            'INSERT INTO grades
                (student_id, assignment_id, academic_period, task_score, midterm_score, final_exam_score, achievement_note, status)
             VALUES
                (:student, :assignment, :period, :task, :midterm, :final, :note, \'submitted\')
             ON DUPLICATE KEY UPDATE task_score=VALUES(task_score), midterm_score=VALUES(midterm_score),
                final_exam_score=VALUES(final_exam_score), achievement_note=VALUES(achievement_note),
                status=IF(status=\'locked\', status, \'submitted\')'
        );
        $pdo->beginTransaction();
        $savedCount = 0;
        $__whileItems_0 = $students;
        $__whileKeys_0 = array_keys($__whileItems_0);
        $__whileIndex_0 = -1;
        while (++$__whileIndex_0 < count($__whileKeys_0)) {
            $studentId = $__whileKeys_0[$__whileIndex_0];
            $scores = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]];
            if (!is_array($scores)) {
                continue;
            }
            $studentStatement->execute([
                'student' => (int) $studentId,
                'assignment' => $assignmentId,
                'teacher' => $user['id'],
            ]);
            if (!$studentStatement->fetchColumn()) {
                continue;
            }
            $values = [];
            $__whileItems_1 = ['task', 'midterm', 'final'];
            $__whileKeys_1 = array_keys($__whileItems_1);
            $__whileIndex_1 = -1;
            while (++$__whileIndex_1 < count($__whileKeys_1)) {
                $field = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]];
                $raw = trim((string) ($scores[$field] ?? ''));
                if ($raw === '') {
                    $pdo->rollBack();
                    flash('Lengkapi semua nilai asesmen sebelum mengirim ke wali kelas.', 'error');
                    redirect('index.php?tab=grades&assignment_id=' . $assignmentId . '&period=' . rawurlencode($period));
                } elseif (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > 100) {
                    $pdo->rollBack();
                    flash('Nilai harus berupa angka antara 0 sampai 100.', 'error');
                    redirect('index.php?tab=grades&assignment_id=' . $assignmentId . '&period=' . rawurlencode($period));
                } else {
                    $values[$field] = (float) $raw;
                }
            }
            $achievementNote = trim((string) ($scores['note'] ?? ''));
            if ($achievementNote === '' || mb_strlen($achievementNote) > 255) {
                $pdo->rollBack();
                flash('Deskripsi capaian pembelajaran wajib diisi dan maksimal 255 karakter.', 'error');
                redirect('index.php?tab=grades&assignment_id=' . $assignmentId . '&period=' . rawurlencode($period));
            }
            $saveStatement->execute([
                'student' => (int) $studentId,
                'assignment' => $assignmentId,
                'period' => $period,
                'task' => $values['task'],
                'midterm' => $values['midterm'],
                'final' => $values['final'],
                'note' => $achievementNote,
            ]);
            $savedCount++;
        }
        if ($savedCount === 0) {
            $pdo->rollBack();
            flash('Tidak ada siswa yang cocok dengan penugasan ini.', 'error');
            redirect('index.php?tab=grades&assignment_id=' . $assignmentId . '&period=' . rawurlencode($period));
        }
        $pdo->commit();
        flash('Nilai tersimpan dan dikirim untuk diperiksa wali kelas.');
        redirect('index.php?tab=grades&assignment_id=' . $assignmentId . '&period=' . rawurlencode($period));
    }

    if ($action === 'save_detail') {
        $classId = (int) ($_POST['class_id'] ?? 0);
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $period = trim((string) ($_POST['academic_period'] ?? ''));
        if (!in_array($period, $periods, true)
            || !in_array($classId, array_map(static fn(array $class): int => (int) $class['id'], $homerooms), true)) {
            http_response_code(403);
            exit('Anda bukan wali kelas untuk rombongan belajar ini.');
        }
        $statement = $pdo->prepare(
            'SELECT s.id FROM students s JOIN classes c ON c.id=s.class_id
             WHERE s.id=:student AND c.id=:class_id AND c.homeroom_id=:teacher'
        );
        $statement->execute(['student' => $studentId, 'class_id' => $classId, 'teacher' => $user['id']]);
        if (!$statement->fetchColumn()) {
            http_response_code(403);
            exit('Siswa tidak berada di rombongan belajar Anda.');
        }
        $characterNote = trim((string) ($_POST['character_note'] ?? ''));
        $homeroomNote = trim((string) ($_POST['homeroom_note'] ?? ''));
        if ($characterNote === '' || mb_strlen($characterNote) > 65535
            || $homeroomNote === '' || mb_strlen($homeroomNote) > 65535) {
            flash('Catatan perkembangan karakter dan catatan wali kelas wajib diisi.', 'error');
            redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
        }
        $statement = $pdo->prepare(
            'SELECT id FROM report_cards WHERE student_id=:student AND academic_period=:period'
        );
        $statement->execute(['student' => $studentId, 'period' => $period]);
        if ($statement->fetchColumn()) {
            flash('Rapor sudah dikunci operator dan tidak dapat diubah.', 'error');
            redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
        }
        $statement = $pdo->prepare(
            'INSERT INTO report_details
                (student_id, academic_period, attendance_sick, attendance_permit, attendance_absent,
                 extracurricular, character_note, homeroom_note, is_validated, validated_by)
             VALUES (:student, :period, :sick, :permit, :absent, :extra, :character, :note, 0, NULL)
             ON DUPLICATE KEY UPDATE attendance_sick=VALUES(attendance_sick),
                 attendance_permit=VALUES(attendance_permit), attendance_absent=VALUES(attendance_absent),
                 extracurricular=VALUES(extracurricular), character_note=VALUES(character_note),
                 homeroom_note=VALUES(homeroom_note), is_validated=0, validated_by=NULL'
        );
        $statement->execute([
            'student' => $studentId,
            'period' => $period,
            'sick' => max(0, min(255, (int) ($_POST['attendance_sick'] ?? 0))),
            'permit' => max(0, min(255, (int) ($_POST['attendance_permit'] ?? 0))),
            'absent' => max(0, min(255, (int) ($_POST['attendance_absent'] ?? 0))),
            'extra' => trim((string) ($_POST['extracurricular'] ?? '')),
            'character' => $characterNote,
            'note' => $homeroomNote,
        ]);
        flash('Catatan rapor siswa berhasil disimpan.');
        redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
    }

    if ($action === 'validate_class') {
        $classId = (int) ($_POST['class_id'] ?? 0);
        $period = trim((string) ($_POST['academic_period'] ?? ''));
        if (!in_array($period, $periods, true)
            || !in_array($classId, array_map(static fn(array $class): int => (int) $class['id'], $homerooms), true)) {
            http_response_code(403);
            exit('Anda bukan wali kelas untuk rombongan belajar ini.');
        }
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM report_cards r JOIN students s ON s.id=r.student_id
             WHERE s.class_id=:class_id AND r.academic_period=:period'
        );
        $statement->execute(['class_id' => $classId, 'period' => $period]);
        if ((int) $statement->fetchColumn() > 0) {
            flash('Rapor periode ini sudah diterbitkan dan dikunci operator.', 'error');
            redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
        }
        $statement = $pdo->prepare(
            'SELECT s.id,
                (SELECT COUNT(*) FROM class_subjects cs WHERE cs.class_id = s.class_id) AS expected,
                (SELECT COUNT(*) FROM teaching_assignments a
                 JOIN class_subjects cs ON cs.class_id = a.class_id AND cs.subject_id = a.subject_id
                 JOIN grades g ON g.assignment_id=a.id AND g.student_id=s.id
                 WHERE a.class_id=s.class_id AND g.academic_period=:period AND g.status IN (\'submitted\', \'validated\')
                   AND g.task_score IS NOT NULL AND g.midterm_score IS NOT NULL
                   AND g.final_exam_score IS NOT NULL AND TRIM(g.achievement_note) <> \'\') AS completed,
                (SELECT is_validated FROM report_details d
                 WHERE d.student_id=s.id AND d.academic_period=:detail_period
                   AND TRIM(d.character_note) <> \'\' AND TRIM(d.homeroom_note) <> \'\') AS details_validated
             FROM students s WHERE s.class_id=:class_id
               AND (s.status=\'active\' OR s.graduation_year=:school_year)'
        );
        $statement->execute(['period' => $period, 'detail_period' => $period, 'class_id' => $classId, 'school_year' => substr($period, 0, 9)]);
        $rows = $statement->fetchAll();
        $incomplete = count($rows) === 0;
        $__whileItems_2 = $rows;
        $__whileKeys_2 = array_keys($__whileItems_2);
        $__whileIndex_2 = -1;
        while (++$__whileIndex_2 < count($__whileKeys_2)) {
            $row = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]];
            if ((int) $row['expected'] === 0
                || (int) $row['expected'] !== (int) $row['completed']
                || $row['details_validated'] === null) {
                $incomplete = true;
                break;
            }
        }
        if ($incomplete) {
            flash('Belum dapat divalidasi. Pastikan seluruh mapel sudah mengirim nilai dan catatan rapor setiap siswa sudah disimpan.', 'error');
            redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
        }
        $pdo->beginTransaction();
        $statement = $pdo->prepare(
            'UPDATE grades g JOIN teaching_assignments a ON a.id=g.assignment_id
             SET g.status=\'validated\' WHERE a.class_id=:class_id
             AND g.academic_period=:period AND g.status=\'submitted\''
        );
        $statement->execute(['class_id' => $classId, 'period' => $period]);
        $statement = $pdo->prepare(
            'UPDATE report_details d JOIN students s ON s.id=d.student_id
             SET d.is_validated=1, d.validated_by=:teacher
             WHERE s.class_id=:class_id AND d.academic_period=:period'
        );
        $statement->execute(['teacher' => $user['id'], 'class_id' => $classId, 'period' => $period]);
        $pdo->commit();
        flash('Nilai dan kelengkapan rapor kelas berhasil divalidasi. Operator dapat menerbitkan rapor.');
        redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
    }
}
