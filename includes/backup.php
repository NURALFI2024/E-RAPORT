<?php
declare(strict_types=1);

function rdm_backup_table_names(PDO $pdo): array
{
    $statement = $pdo->query(
        "SELECT TABLE_NAME
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
         ORDER BY TABLE_NAME"
    );

    return array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
}

function rdm_backup_quote_identifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function rdm_backup_columns(PDO $pdo, string $table): array
{
    $statement = $pdo->query('SHOW COLUMNS FROM ' . rdm_backup_quote_identifier($table));
    return array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
}

function create_rdm_backup(PDO $pdo): array
{
    $tables = [];
    foreach (rdm_backup_table_names($pdo) as $table) {
        $statement = $pdo->query('SELECT * FROM ' . rdm_backup_quote_identifier($table));
        $tables[$table] = $statement->fetchAll();
    }

    return [
        'format' => 'rdm-json',
        'format_version' => 1,
        'created_at' => gmdate('c'),
        'database' => (string) $pdo->query('SELECT DATABASE()')->fetchColumn(),
        'tables' => $tables,
    ];
}

function restore_rdm_backup(PDO $pdo, array $backup): void
{
    if (($backup['format'] ?? null) !== 'rdm-json'
        || (int) ($backup['format_version'] ?? 0) !== 1
        || !is_array($backup['tables'] ?? null)) {
        throw new InvalidArgumentException('Format file backup RDM tidak valid.');
    }

    $backupTables = $backup['tables'];
    $currentTables = rdm_backup_table_names($pdo);
    $backupTableNames = array_keys($backupTables);
    sort($backupTableNames);
    $sortedCurrentTables = $currentTables;
    sort($sortedCurrentTables);

    if ($backupTableNames !== $sortedCurrentTables) {
        throw new InvalidArgumentException('Struktur tabel pada file backup tidak sesuai dengan database saat ini.');
    }

    $tableColumns = [];
    foreach ($currentTables as $table) {
        if (!is_array($backupTables[$table])) {
            throw new InvalidArgumentException("Data tabel {$table} pada file backup tidak valid.");
        }

        $columns = rdm_backup_columns($pdo, $table);
        $sortedColumns = $columns;
        sort($sortedColumns);
        $tableColumns[$table] = $columns;

        foreach ($backupTables[$table] as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException("Baris data tabel {$table} pada file backup tidak valid.");
            }

            $rowColumns = array_keys($row);
            sort($rowColumns);
            if ($rowColumns !== $sortedColumns) {
                throw new InvalidArgumentException("Kolom tabel {$table} pada file backup tidak sesuai.");
            }

            foreach ($row as $value) {
                if ($value !== null && !is_scalar($value)) {
                    throw new InvalidArgumentException("Nilai tabel {$table} pada file backup tidak valid.");
                }
            }
        }
    }

    $pdo->beginTransaction();
    try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($currentTables as $table) {
            $pdo->exec('DELETE FROM ' . rdm_backup_quote_identifier($table));
        }

        foreach ($currentTables as $table) {
            $columns = $tableColumns[$table];
            $columnList = implode(', ', array_map('rdm_backup_quote_identifier', $columns));
            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            $statement = $pdo->prepare(
                'INSERT INTO ' . rdm_backup_quote_identifier($table)
                . ' (' . $columnList . ') VALUES (' . $placeholders . ')'
            );

            foreach ($backupTables[$table] as $row) {
                $statement->execute(array_map(
                    static fn(string $column): mixed => $row[$column],
                    $columns
                ));
            }
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
