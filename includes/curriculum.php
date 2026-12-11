<?php
declare(strict_types=1);

function curriculum_options(): array
{
    return ['Kurikulum Merdeka', 'Kurikulum 2013'];
}

function normalize_curriculum_selection(mixed $value): ?array
{
    if (!is_array($value) || $value === []) {
        return null;
    }

    $curriculums = [];
    foreach ($value as $curriculum) {
        if (!is_string($curriculum) || !in_array($curriculum, curriculum_options(), true)) {
            return null;
        }
        $curriculums[] = $curriculum;
    }

    return array_values(array_unique($curriculums));
}

function sync_class_subjects(PDO $pdo, int $classId): void
{
    $statement = $pdo->prepare('SELECT curriculum FROM classes WHERE id = :id');
    $statement->execute(['id' => $classId]);
    $curriculum = $statement->fetchColumn();
    if (!is_string($curriculum)) {
        throw new RuntimeException('Kurikulum kelas tidak ditemukan.');
    }

    $statement = $pdo->prepare('DELETE FROM class_subjects WHERE class_id = :class_id');
    $statement->execute(['class_id' => $classId]);
    $statement = $pdo->prepare(
        'INSERT INTO class_subjects (class_id, subject_id)
         SELECT :class_id, s.id
         FROM subjects AS s
         WHERE EXISTS (
             SELECT 1 FROM subject_curricula AS mapping
             WHERE mapping.subject_id = s.id AND mapping.curriculum = :curriculum
         ) OR s.curriculum_group IN (\'Madrasah\', \'Muatan Lokal\')'
    );
    $statement->execute(['class_id' => $classId, 'curriculum' => $curriculum]);
}

function sync_all_class_subjects(PDO $pdo): void
{
    $pdo->exec('DELETE FROM class_subjects');
    $pdo->exec(
        'INSERT INTO class_subjects (class_id, subject_id)
         SELECT c.id, s.id
         FROM classes AS c
         CROSS JOIN subjects AS s
         WHERE EXISTS (
             SELECT 1 FROM subject_curricula AS mapping
             WHERE mapping.subject_id = s.id AND mapping.curriculum = c.curriculum
         ) OR s.curriculum_group IN (\'Madrasah\', \'Muatan Lokal\')'
    );
}

function replace_subject_curricula(PDO $pdo, int $subjectId, array $curriculums): void
{
    $statement = $pdo->prepare('DELETE FROM subject_curricula WHERE subject_id = :subject_id');
    $statement->execute(['subject_id' => $subjectId]);
    $statement = $pdo->prepare(
        'INSERT INTO subject_curricula (subject_id, curriculum) VALUES (:subject_id, :curriculum)'
    );
    foreach ($curriculums as $curriculum) {
        $statement->execute(['subject_id' => $subjectId, 'curriculum' => $curriculum]);
    }
}
