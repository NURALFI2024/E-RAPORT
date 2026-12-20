<?php
declare(strict_types=1);
require_once __DIR__ . '/subjects.php';
require_once __DIR__ . '/curriculum.php';

function rdm_backup_tables(): array
{
    return [
        'users',
        'teacher_profiles',
        'classes',
        'class_coordinators',
        'students',
        'subjects',
        'subject_curricula',
        'class_subjects',
        'extracurriculars',
        'extracurricular_coordinators',
        'activity_assignments',
        'academic_periods',
        'teaching_assignments',
        'class_subject_kkm',
        'report_level_kkm',
        'student_movements',
        'grades',
        'p5_projects',
        'p5_assessments',
        'report_details',
        'report_cards',
        'school_profile',
        'app_settings',
    ];
}

function create_rdm_backup(PDO $pdo): array
{
    $tables = [];
    foreach (rdm_backup_tables() as $table) {
        $tables[$table] = $pdo->query('SELECT * FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC);
    }

    return [
        'format' => 'rdm-lite-backup',
        'version' => 1,
        'created_at' => date(DATE_ATOM),
        'tables' => $tables,
    ];
}

function restore_rdm_backup(PDO $pdo, array $backup): void
{
    $tableOrder = rdm_backup_tables();
    $legacyColumnDefaults = [
        'users' => ['employee_number' => null],
        'students' => [
            'nisn' => null,
            'gender' => 'L',
            'birth_place' => '',
            'birth_date' => null,
            'photo_path' => null,
            'status' => 'active',
            'graduation_year' => null,
        ],
        'report_cards' => ['class_id' => null],
        'classes' => [
            'major' => 'UMUM',
            'class_type' => 'Paket',
            'curriculum' => 'Kurikulum Merdeka',
        ],
        'subjects' => [
            'curriculum_group' => 'Intrakurikuler',
            'parent_subject_code' => '',
            'parent_group' => '',
            'major' => 'UMUM',
            'weekly_hours' => 0,
            'sort_order' => 0,
        ],
        'grades' => ['achievement_note' => ''],
    ];
    $backupTables = $backup['tables'] ?? null;
    if (($backup['format'] ?? null) !== 'rdm-lite-backup'
        || ($backup['version'] ?? null) !== 1
        || !is_array($backupTables)) {
        throw new InvalidArgumentException('Format file backup tidak dikenali.');
    }

    $providedTables = array_keys($backupTables);
    $legacyTables = [];
    foreach ([
        'school_profile',
        'app_settings',
        'subject_curricula',
        'class_subjects',
        'activity_assignments',
        'class_subject_kkm',
        'student_movements',
        'teacher_profiles',
        'class_coordinators',
        'extracurricular_coordinators',
        'report_level_kkm',
    ] as $optionalTable) {
        if (!array_key_exists($optionalTable, $backupTables)) {
            $legacyTables[$optionalTable] = true;
            $backupTables[$optionalTable] = [];
        }
    }
    $expectedTables = $tableOrder;
    foreach (array_keys($legacyTables) as $legacyTable) {
        $expectedTables = array_values(array_diff($expectedTables, [$legacyTable]));
    }
    sort($providedTables);
    sort($expectedTables);
    if ($providedTables !== $expectedTables) {
        throw new InvalidArgumentException('Isi file backup tidak sesuai dengan struktur aplikasi.');
    }

    $columnsByTable = [];
    foreach ($tableOrder as $table) {
        if (!is_array($backupTables[$table])) {
            throw new InvalidArgumentException('Data tabel ' . $table . ' pada backup tidak valid.');
        }
        $columns = $pdo->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_COLUMN);
        $expectedColumns = $columns;
        sort($expectedColumns);
        foreach ($backupTables[$table] as $rowIndex => $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('Baris data pada tabel ' . $table . ' tidak valid.');
            }
            $rowColumns = array_keys($row);
            sort($rowColumns);
            $unexpectedColumns = array_diff($rowColumns, $expectedColumns);
            $missingColumns = array_diff($columns, $rowColumns);
            $unsupportedMissingColumns = array_diff(
                $missingColumns,
                array_keys($legacyColumnDefaults[$table] ?? [])
            );
            if ($unexpectedColumns !== [] || $unsupportedMissingColumns !== []) {
                throw new InvalidArgumentException('Kolom pada tabel ' . $table . ' tidak cocok dengan database.');
            }
            foreach ($missingColumns as $column) {
                $row[$column] = $table === 'subjects' && $column === 'parent_group'
                    ? subject_parent_group((string) ($row['subject_name'] ?? ''))
                    : $legacyColumnDefaults[$table][$column];
            }
            foreach ($row as $value) {
                if ($value !== null && !is_scalar($value)) {
                    throw new InvalidArgumentException('Nilai data pada tabel ' . $table . ' tidak valid.');
                }
            }
            $backupTables[$table][$rowIndex] = $row;
        }
        $columnsByTable[$table] = $columns;
    }

    try {
        $pdo->beginTransaction();
        foreach (array_reverse($tableOrder) as $table) {
            $pdo->exec('DELETE FROM `' . $table . '`');
        }
        foreach ($tableOrder as $table) {
            $columns = $columnsByTable[$table];
            if ($backupTables[$table] === []) {
                continue;
            }
            $quotedColumns = '`' . implode('`,`', $columns) . '`';
            $placeholders = implode(',', array_fill(0, count($columns), '?'));
            $insert = $pdo->prepare('INSERT INTO `' . $table . '` (' . $quotedColumns . ') VALUES (' . $placeholders . ')');
            foreach ($backupTables[$table] as $row) {
                $values = array_map(static fn(string $column): mixed => $row[$column], $columns);
                $insert->execute($values);
            }
        }
        if (isset($legacyTables['subject_curricula'])) {
            $pdo->exec(
                'INSERT IGNORE INTO subject_curricula (subject_id, curriculum)
                 SELECT id, \'Kurikulum Merdeka\' FROM subjects
                 UNION ALL
                 SELECT id, \'Kurikulum 2013\' FROM subjects'
            );
        }
        if (isset($legacyTables['class_subjects'])) {
            sync_all_class_subjects($pdo);
        }
        $pdo->commit();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
