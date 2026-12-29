<?php

declare(strict_types=1);

namespace Trunk\Database\Migration;

use Closure;
use Throwable;
use Trunk\Database\Connection\Connection;
use Trunk\Database\Connection\QueryLog;
use Trunk\Database\Exception\MigrationException;
use Trunk\Database\Exception\QueryException;
use Trunk\Database\Schema\Schema;

/**
 * Runs and rolls back migration files. Each migration runs in a transaction where the database can
 * roll back DDL (SQLite, PostgreSQL); MySQL cannot, so a failed MySQL migration may be half applied,
 * and the error then lists the statements that had already run.
 */
final readonly class Migrator
{
    public function __construct(
        private Connection $connection,
        private Schema $schema,
        private MigrationRepository $repository,
        private string $path,
    ) {}

    public function directory(): string
    {
        return $this->path;
    }

    /**
     * @return list<MigrationFile> every migration file, oldest first
     */
    public function files(): array
    {
        $files = is_dir($this->path) ? (glob($this->path . '/*.php') ?: []) : [];
        sort($files);

        return array_map(MigrationFile::fromPath(...), $files);
    }

    /**
     * Runs every pending migration and returns their names.
     *
     * @return list<string>
     */
    public function migrate(): array
    {
        $this->repository->ensureTable();
        $ran = $this->repository->ran();
        $batch = $this->repository->nextBatch();
        $done = [];

        foreach ($this->files() as $file) {
            if (isset($ran[$file->name])) {
                continue;
            }

            $this->execute($file, 'up', function () use ($file, $batch): void {
                $this->repository->log($file->name, $batch);
            });
            $done[] = $file->name;
        }

        return $done;
    }

    /**
     * Rolls back the last batch, or the last `$steps` migrations when given. Returns their names.
     *
     * @return list<string>
     */
    public function rollback(int $steps = 0): array
    {
        $this->repository->ensureTable();
        $ran = array_reverse($this->repository->ran(), true);
        $files = [];

        foreach ($this->files() as $file) {
            $files[$file->name] = $file;
        }

        if ($ran === []) {
            return [];
        }

        $selected = $steps > 0 ? \array_slice($ran, 0, $steps, true) : array_filter($ran, static fn(int $batch): bool => $batch === max($ran));
        $rolled = [];

        foreach (array_keys($selected) as $name) {
            $file = $files[$name] ?? throw new MigrationException(\sprintf('Cannot roll back %s: its file is missing from the migrations directory.', $name));
            $this->execute($file, 'down', function () use ($name): void {
                $this->repository->remove($name);
            });
            $rolled[] = $name;
        }

        return $rolled;
    }

    /**
     * @return list<array{name: string, ran: bool, batch: int|null}>
     */
    public function status(): array
    {
        $this->repository->ensureTable();
        $ran = $this->repository->ran();

        return array_map(static fn(MigrationFile $f): array => ['name' => $f->name, 'ran' => isset($ran[$f->name]), 'batch' => $ran[$f->name] ?? null], $this->files());
    }

    /**
     * Drops every table, then runs all migrations again. Destructive.
     *
     * @return list<string>
     */
    public function fresh(): array
    {
        $this->schema->dropAllTables();

        return $this->migrate();
    }

    /**
     * @param Closure(): void $record what to store once the migration has succeeded
     */
    private function execute(MigrationFile $file, string $direction, Closure $record): void
    {
        $migration = $file->load();
        $work = function () use ($migration, $direction, $record): void {
            ($direction === 'up' ? $migration->up : $migration->down)($this->schema, $this->connection);
            $record();
        };

        $atomic = $this->connection->driver()->supportsTransactionalDdl();
        $journal = new QueryLog();

        try {
            $atomic ? $this->connection->transaction($work) : $this->connection->journal($journal, $work);
        } catch (Throwable $e) {
            throw new MigrationException(\sprintf('Migration %s failed while running %s(): %s', $file->name, $direction, $e->getMessage()) . ($atomic ? '' : $this->leftBehind($journal, $e)), 0, $e);
        }
    }

    /**
     * What a failed migration has already changed on a database that cannot undo it, and how to go on.
     */
    private function leftBehind(QueryLog $journal, Throwable $error): string
    {
        $failed = $error instanceof QueryException ? "\nThe statement that failed: " . self::shorten($error->sql) : '';
        $done = [];

        foreach ($journal->entries() as $entry) {
            if (preg_match('/^\s*(?:SELECT|SHOW|SET)\b/i', $entry['sql']) !== 1) {
                $done[] = \sprintf("\n  %d. %s", \count($done) + 1, self::shorten($entry['sql']));
            }
        }

        if ($done === []) {
            return $failed . "\nNothing had been changed yet, so it can be run again once it is fixed.";
        }

        return $failed . "\nThis database cannot roll back table changes. These statements had already run and may still be in effect:" . implode('', $done)
            . "\nBefore running it again, undo them, or make the migration skip what exists with \$schema->hasTable(), hasColumn() and hasIndex().";
    }

    private static function shorten(string $sql): string
    {
        $sql = trim((string) preg_replace('/\s+/', ' ', $sql));

        return mb_strlen($sql) > 300 ? mb_substr($sql, 0, 300) . '...' : $sql;
    }
}
