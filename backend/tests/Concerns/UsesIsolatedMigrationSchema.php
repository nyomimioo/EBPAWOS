<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

trait UsesIsolatedMigrationSchema
{
    private static array $isolatedMigrationPdos = [];

    abstract protected function isolatedMigrationConnection(): string;

    abstract protected function isolatedMigrationCutoff(): ?string;

    protected function setUp(): void
    {
        parent::setUp();

        $connectionName = $this->isolatedMigrationConnection();
        $connectionConfig = config('database.connections.sqlite');
        $connectionConfig['database'] = ':memory:';

        config([
            'database.connections.'.$connectionName => $connectionConfig,
            'database.default' => $connectionName,
        ]);
        DB::setDefaultConnection($connectionName);
        DB::purge($connectionName);

        $connection = DB::connection($connectionName);

        if (isset(self::$isolatedMigrationPdos[$connectionName])) {
            $connection->setPdo(self::$isolatedMigrationPdos[$connectionName]);
            $connection->setReadPdo(null);
        } else {
            $migrationFiles = File::glob(database_path('migrations/*.php'));
            $cutoff = $this->isolatedMigrationCutoff();

            if ($cutoff !== null) {
                $migrationFiles = array_values(array_filter(
                    $migrationFiles,
                    static fn (string $path): bool => basename($path) <= $cutoff
                ));
            }

            $migrator = app('migrator');
            $migrator->usingConnection($connectionName, function () use ($migrator, $migrationFiles): void {
                $repository = $migrator->getRepository();

                if (! $repository->repositoryExists()) {
                    $repository->createRepository();
                }

                $migrator->run($migrationFiles);
            });

            self::$isolatedMigrationPdos[$connectionName] = $connection->getPdo();
        }

        $connection->beginTransaction();

        $this->beforeApplicationDestroyed(static function () use ($connection): void {
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
        });
    }
}
