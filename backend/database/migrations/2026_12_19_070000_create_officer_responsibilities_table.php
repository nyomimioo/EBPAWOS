<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['departments', 'roles', 'users'] as $table) {
            if (! $this->hasTable($table)) {
                throw new RuntimeException("Officer responsibilities require the existing {$table} table.");
            }
        }

        if (! $this->hasTable('officer_responsibilities')) {
            Schema::create('officer_responsibilities', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('department_id');
                $table->unsignedInteger('officer_role_id');
                $table->unsignedBigInteger('primary_officer_id');
                $table->unsignedBigInteger('assigned_by');
                $table->timestamps();
                $table->unique(['department_id', 'officer_role_id'], 'offresp_dept_role_unique');
                $table->index('primary_officer_id', 'offresp_primary_idx');
            });
        }

        if (! $this->hasTable('officer_responsibility_backups')) {
            Schema::create('officer_responsibility_backups', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('officer_responsibility_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('assigned_by');
                $table->boolean('is_active')->default(true);
                $table->dateTime('revoked_at')->nullable();
                $table->unsignedBigInteger('revoked_by')->nullable();
                $table->timestamps();
                $table->unique(['officer_responsibility_id', 'user_id'], 'offresp_backup_unique');
                $table->index(['officer_responsibility_id', 'is_active'], 'offresp_backup_active_idx');
            });
        }

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->ensureForeignKeys('officer_responsibilities', [
                ['department_id', 'departments', 'offresp_department_fk'],
                ['officer_role_id', 'roles', 'offresp_role_fk'],
                ['primary_officer_id', 'users', 'offresp_primary_fk'],
                ['assigned_by', 'users', 'offresp_assigned_fk'],
            ]);
            $this->ensureForeignKeys('officer_responsibility_backups', [
                ['officer_responsibility_id', 'officer_responsibilities', 'offresp_backup_resp_fk'],
                ['user_id', 'users', 'offresp_backup_user_fk'],
                ['assigned_by', 'users', 'offresp_backup_assigned_fk'],
                ['revoked_by', 'users', 'offresp_backup_revoked_fk'],
            ]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Officer responsibility mappings are forward-only; rollback must not delete responsibility records.'
        );
    }

    private function ensureForeignKeys(string $tableName, array $foreignKeys): void
    {
        foreach ($foreignKeys as [$column, $referencedTable, $name]) {
            $connection = DB::connection();
            $exists = $this->inspectSchema(fn () => $connection->select(
                'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                   AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = "FOREIGN KEY"',
                [$tableName, $name]
            ));
            if ($exists !== []) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($column, $referencedTable, $name): void {
                $table->foreign($column, $name)->references('id')->on($referencedTable);
            });
        }
    }

    private function hasTable(string $table): bool
    {
        $connection = DB::connection();
        $schema = $connection->getSchemaBuilder();

        return $this->inspectSchema(fn () => $schema->hasTable($table));
    }

    private function inspectSchema(callable $callback): mixed
    {
        $connection = DB::connection();
        $wasLogging = $connection->logging();
        $connection->disableQueryLog();

        try {
            return $connection->withoutPretending($callback);
        } finally {
            if ($wasLogging) {
                $connection->enableQueryLog();
            }
        }
    }
};
