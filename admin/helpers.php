<?php
declare(strict_types=1);

/** "2026/2027 - Genap" => "2026/2027"; null jika format tahun ajaran tidak valid. */
function school_year_from_period(string $period): ?string
{
    if (!preg_match('/^(\d{4})\/(\d{4})(?!\d)/', $period, $match) || (int) $match[2] !== (int) $match[1] + 1) {
        return null;
    }

    return $match[1] . '/' . $match[2];
}

function publish_eligible_reports(PDO $pdo, string $period, int $operatorId, ?int $classId = null): array
{
    $classFilter = $classId === null ? '' : ' AND s.class_id = :class_id';
    $statement = $pdo->prepare(
        'SELECT s.id, s.class_id,
                (SELECT COUNT(*) FROM class_subjects cs WHERE cs.class_id = s.class_id) AS expected,
                (SELECT COUNT(DISTINCT cs.subject_id) FROM teaching_assignments a
                 JOIN class_subjects cs ON cs.class_id = a.class_id AND cs.subject_id = a.subject_id
                 JOIN grades g ON g.assignment_id = a.id AND g.student_id = s.id
                 WHERE a.class_id = s.class_id AND g.academic_period = :period AND g.status = \'validated\'
                   AND g.task_score IS NOT NULL AND g.midterm_score IS NOT NULL
                   AND g.final_exam_score IS NOT NULL AND TRIM(g.achievement_note) <> \'\') AS completed,
                (SELECT is_validated FROM report_details d
                 WHERE d.student_id = s.id AND d.academic_period = :detail_period
                   AND TRIM(d.character_note) <> \'\' AND TRIM(d.homeroom_note) <> \'\') AS details_validated
         FROM students s WHERE s.status = \'active\'' . $classFilter
    );
    $parameters = ['period' => $period, 'detail_period' => $period];
    if ($classId !== null) {
        $parameters['class_id'] = $classId;
    }
    $statement->execute($parameters);
    $eligible = [];
    $blocked = 0;
    $__whileItems_0 = $statement->fetchAll();
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = -1;
    while (++$__whileIndex_0 < count($__whileKeys_0)) {
        $row = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]];
        if ((int) $row['expected'] > 0
            && (int) $row['expected'] === (int) $row['completed']
            && (int) $row['details_validated'] === 1) {
            $eligible[] = ['student_id' => (int) $row['id'], 'class_id' => (int) $row['class_id']];
        } else {
            $blocked++;
        }
    }
    if ($eligible === []) {
        return ['eligible' => 0, 'blocked' => $blocked, 'classes' => 0];
    }

    $insert = $pdo->prepare(
        'INSERT INTO report_cards (student_id, class_id, academic_period, generated_by)
         VALUES (:student_id, :class_id, :period, :operator_id)
         ON DUPLICATE KEY UPDATE class_id = VALUES(class_id), status = \'locked\',
            generated_by = VALUES(generated_by), generated_at = CURRENT_TIMESTAMP'
    );
    $pdo->beginTransaction();
    try {
        $__whileItems_1 = $eligible;
        $__whileKeys_1 = array_keys($__whileItems_1);
        $__whileIndex_1 = -1;
        while (++$__whileIndex_1 < count($__whileKeys_1)) {
            $eligibleStudent = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]];
            $insert->execute([
                'student_id' => $eligibleStudent['student_id'],
                'class_id' => $eligibleStudent['class_id'],
                'period' => $period,
                'operator_id' => $operatorId,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return [
        'eligible' => count($eligible),
        'blocked' => $blocked,
        'classes' => count(array_unique(array_column($eligible, 'class_id'))),
    ];
}

