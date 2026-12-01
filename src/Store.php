<?php
declare(strict_types=1);

namespace CampusMarketplace\Persistence;

use PDO;
use PDOException;
use RuntimeException;

const SCHEMA_FILE = __DIR__ . '/../data/schema.sql';
const SEED_FILE = __DIR__ . '/../data/seed.sql';

/**
 * Open the SQLite database, creating its tables when they do not exist yet.
 * Connections are reused for the rest of the request.
 */
function openDatabase(string $databaseFile): PDO
{
    static $connections = [];
    $postgresDsn = getenv('MARKETPLACE_POSTGRES_DSN');
    if ($postgresDsn !== false && $postgresDsn !== '') {
        if (!isset($connections[$postgresDsn])) {
            try {
                $connections[$postgresDsn] = new PDO(
                    $postgresDsn,
                    getenv('MARKETPLACE_POSTGRES_USER') ?: null,
                    getenv('MARKETPLACE_POSTGRES_PASSWORD') ?: null,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
                );
                $connections[$postgresDsn]->exec('SET search_path TO marketplace');
            } catch (PDOException $error) {
                unset($connections[$postgresDsn]);
                throw new RuntimeException('Unable to open the database.', 0, $error);
            }
        }
        return $connections[$postgresDsn];
    }

    if (isset($connections[$databaseFile])) {
        return $connections[$databaseFile];
    }

    $directory = dirname($databaseFile);
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create the data directory.');
    }

    try {
        $database = new PDO('sqlite:' . $databaseFile, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $database->exec('PRAGMA foreign_keys = ON');
        $database->exec(readSqlFile(SCHEMA_FILE));
    } catch (PDOException $error) {
        throw new RuntimeException('Unable to open the database.', 0, $error);
    }

    return $connections[$databaseFile] = $database;
}

/**
 * Open the database and load the sample data the first time it is created.
 * Later runs never reseed, so deleted sample records stay deleted.
 */
function openSeededDatabase(string $databaseFile, string $seedFile = SEED_FILE): PDO
{
    $isNew = !is_file($databaseFile) || filesize($databaseFile) === 0;
    $database = openDatabase($databaseFile);
    if ($isNew && $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        inTransaction($database, fn () => $database->exec(readSqlFile($seedFile)));
    }

    return $database;
}

function readSqlFile(string $path): string
{
    $sql = file_get_contents($path);
    if ($sql === false) {
        throw new RuntimeException("Unable to read $path.");
    }

    return $sql;
}

function fetchOne(PDO $database, string $sql, array $parameters = []): ?array
{
    $statement = $database->prepare($sql);
    $statement->execute($parameters);
    $row = $statement->fetch();

    return $row === false ? null : $row;
}

function fetchAll(PDO $database, string $sql, array $parameters = []): array
{
    $statement = $database->prepare($sql);
    $statement->execute($parameters);

    return $statement->fetchAll();
}

function execute(PDO $database, string $sql, array $parameters = []): int
{
    $statement = $database->prepare($sql);
    $statement->execute($parameters);

    return $statement->rowCount();
}

/** Insert one row. Table and column names come from code, never from requests. */
function insertRow(PDO $database, string $table, array $row): void
{
    $columns = array_keys($row);
    foreach ([$table, ...$columns] as $identifier) {
        if (preg_match('/^[a-z_]+$/', (string) $identifier) !== 1) {
            throw new RuntimeException("Invalid SQL identifier: $identifier");
        }
    }

    $placeholders = array_map(fn (string $column) => ":$column", $columns);
    execute(
        $database,
        sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', $columns), implode(', ', $placeholders)),
        $row
    );
}

/** Update the given columns of one row by its id. */
function updateRow(PDO $database, string $table, string $id, array $changes): void
{
    $assignments = [];
    foreach (array_keys($changes) as $column) {
        if (preg_match('/^[a-z_]+$/', (string) $column) !== 1 || preg_match('/^[a-z_]+$/', $table) !== 1) {
            throw new RuntimeException("Invalid SQL identifier: $column");
        }
        $assignments[] = "$column = :$column";
    }

    execute($database, sprintf('UPDATE %s SET %s WHERE id = :id', $table, implode(', ', $assignments)), [...$changes, 'id' => $id]);
}

/** Run several statements so they all succeed or none are saved. */
function inTransaction(PDO $database, callable $work): mixed
{
    $database->beginTransaction();
    try {
        $result = $work();
        $database->commit();

        return $result;
    } catch (\Throwable $error) {
        $database->rollBack();
        throw $error;
    }
}

function isUniqueViolation(PDOException $error): bool
{
    return $error->getCode() === '23505' || str_contains($error->getMessage(), 'UNIQUE constraint failed');
}

function newId(string $prefix): string
{
    return $prefix . bin2hex(random_bytes(5));
}

/** ISO 8601 UTC timestamp. Postgres uses microseconds to order rapid writes. */
function timestamp(): string
{
    if (getenv('MARKETPLACE_POSTGRES_DSN')) {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
    }
    return gmdate('Y-m-d\TH:i:s\Z');
}
