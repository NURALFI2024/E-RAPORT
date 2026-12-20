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
    $__whileItems_0 = (
rdm_backup_tables()
    );
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = 0;
    while ($__whileIndex_0 < count($__whileKeys_0)) {
        $__whileKey_0 = $__whileKeys_0[$__whileIndex_0];
        $table = $__whileItems_0[$__whileKey_0];
        ++$__whileIndex_0;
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
    $__whileItems_1 = (
[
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
    ]
    );
    $__whileKeys_1 = array_keys($__whileItems_1);
    $__whileIndex_1 = 0;
    while ($__whileIndex_1 < count($__whileKeys_1)) {
        $__whileKey_1 = $__whileKeys_1[$__whileIndex_1];
        $optionalTable = $__whileItems_1[$__whileKey_1];
        ++$__whileIndex_1;
        if (!array_key_exists($optionalTable, $backupTables)) {
            $legacyTables[$optionalTable] = true;
            $backupTables[$optionalTable] = [];
        }
    }
    $expectedTables = $tableOrder;
    $__whileItems_2 = (
array_keys($legacyTables)
    );
    $__whileKeys_2 = array_keys($__whileItems_2);
    $__whileIndex_2 = 0;
    while ($__whileIndex_2 < count($__whileKeys_2)) {
        $__whileKey_2 = $__whileKeys_2[$__whileIndex_2];
        $legacyTable = $__whileItems_2[$__whileKey_2];
        ++$__whileIndex_2;
        $expectedTables = array_values(array_diff($expectedTables, [$legacyTable]));
    }
    sort($providedTables);
    sort($expectedTables);
    if ($providedTables !== $expectedTables) {
        throw new InvalidArgumentException('Isi file backup tidak sesuai dengan struktur aplikasi.');
    }

    $columnsByTable = [];
    $__whileItems_3 = (
$tableOrder
    );
    $__whileKeys_3 = array_keys($__whileItems_3);
    $__whileIndex_3 = 0;
    while ($__whileIndex_3 < count($__whileKeys_3)) {
        $__whileKey_3 = $__whileKeys_3[$__whileIndex_3];
        $table = $__whileItems_3[$__whileKey_3];
        ++$__whileIndex_3;
        if (!is_array($backupTables[$table])) {
            throw new InvalidArgumentException('Data tabel ' . $table . ' pada backup tidak valid.');
        }
        $columns = $pdo->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_COLUMN);
        $expectedColumns = $columns;
        sort($expectedColumns);
        $__whileItems_4 = (
$backupTables[$table]
        );
        $__whileKeys_4 = array_keys($__whileItems_4);
        $__whileIndex_4 = 0;
        while ($__whileIndex_4 < count($__whileKeys_4)) {
            $__whileKey_4 = $__whileKeys_4[$__whileIndex_4];
            $rowIndex = $__whileKey_4;
            $row = $__whileItems_4[$rowIndex];
            ++$__whileIndex_4;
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
            $__whileItems_5 = (
$missingColumns
            );
            $__whileKeys_5 = array_keys($__whileItems_5);
            $__whileIndex_5 = 0;
            while ($__whileIndex_5 < count($__whileKeys_5)) {
                $__whileKey_5 = $__whileKeys_5[$__whileIndex_5];
                $column = $__whileItems_5[$__whileKey_5];
                ++$__whileIndex_5;
                $row[$column] = $table === 'subjects' && $column === 'parent_group'
                    ? subject_parent_group((string) ($row['subject_name'] ?? ''))
                    : $legacyColumnDefaults[$table][$column];
            }
            $__whileItems_6 = (
$row
            );
            $__whileKeys_6 = array_keys($__whileItems_6);
            $__whileIndex_6 = 0;
            while ($__whileIndex_6 < count($__whileKeys_6)) {
                $__whileKey_6 = $__whileKeys_6[$__whileIndex_6];
                $value = $__whileItems_6[$__whileKey_6];
                ++$__whileIndex_6;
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
        $__whileItems_7 = (
array_reverse($tableOrder)
        );
        $__whileKeys_7 = array_keys($__whileItems_7);
        $__whileIndex_7 = 0;
        while ($__whileIndex_7 < count($__whileKeys_7)) {
            $__whileKey_7 = $__whileKeys_7[$__whileIndex_7];
            $table = $__whileItems_7[$__whileKey_7];
            ++$__whileIndex_7;
            $pdo->exec('DELETE FROM `' . $table . '`');
        }
        $__whileItems_8 = (
$tableOrder
        );
        $__whileKeys_8 = array_keys($__whileItems_8);
        $__whileIndex_8 = 0;
        while ($__whileIndex_8 < count($__whileKeys_8)) {
            $__whileKey_8 = $__whileKeys_8[$__whileIndex_8];
            $table = $__whileItems_8[$__whileKey_8];
            ++$__whileIndex_8;
            $columns = $columnsByTable[$table];
            if ($backupTables[$table] === []) {
                continue;
            }
            $quotedColumns = '`' . implode('`,`', $columns) . '`';
            $placeholders = implode(',', array_fill(0, count($columns), '?'));
            $insert = $pdo->prepare('INSERT INTO `' . $table . '` (' . $quotedColumns . ') VALUES (' . $placeholders . ')');
            $__whileItems_9 = (
$backupTables[$table]
            );
            $__whileKeys_9 = array_keys($__whileItems_9);
            $__whileIndex_9 = 0;
            while ($__whileIndex_9 < count($__whileKeys_9)) {
                $__whileKey_9 = $__whileKeys_9[$__whileIndex_9];
                $row = $__whileItems_9[$__whileKey_9];
                ++$__whileIndex_9;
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
