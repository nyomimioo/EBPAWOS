<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['departments', 'users', 'roles', 'lookup_values'] as $table) {
            if (! $this->hasTable($table)) {
                throw new RuntimeException("Officer Acting Assignment requires the existing {$table} table.");
            }
        }

        if (! $this->hasTable('officer_acting_assignments')) {
            Schema::create('officer_acting_assignments', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('department_id');
                $table->unsignedInteger('officer_role_id');
                $table->unsignedBigInteger('original_officer_id');
                $table->unsignedBigInteger('acting_officer_id');
                $table->unsignedBigInteger('assigned_by');
                $table->unsignedInteger('status_id');
                $table->dateTime('effective_start_at');
                $table->dateTime('effective_end_at');
                $table->text('reason');
                $table->dateTime('activated_at')->nullable();
                $table->dateTime('revoked_at')->nullable();
                $table->unsignedBigInteger('revoked_by')->nullable();
                $table->text('revocation_reason')->nullable();
                $table->timestamps();

                $table->index(
                    ['department_id', 'officer_role_id', 'status_id'],
                    'oaa_dept_role_status_idx'
                );
                $table->index(['acting_officer_id'], 'oaa_acting_idx');
                $table->index(['effective_start_at', 'effective_end_at'], 'oaa_period_idx');
            });
        }

        if (! $this->hasTable('officer_acting_assignment_histories')) {
            Schema::create('officer_acting_assignment_histories', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('officer_acting_assignment_id');
                $table->string('event_type', 50);
                $table->unsignedBigInteger('department_id');
                $table->unsignedInteger('officer_role_id');
                $table->unsignedBigInteger('original_officer_id');
                $table->unsignedBigInteger('acting_officer_id');
                $table->unsignedBigInteger('performed_by');
                $table->unsignedInteger('status_id');
                $table->dateTime('effective_start_at');
                $table->dateTime('effective_end_at');
                $table->text('reason')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(
                    'officer_acting_assignment_id',
                    'oaah_assignment_idx'
                );
                $table->index(['department_id', 'officer_role_id'], 'oaah_scope_idx');
                $table->index('event_type', 'oaah_event_idx');
            });
        }

        $this->ensureForeignKeys();
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Officer Acting history is forward-only; rollback must not delete assignment history.'
        );
    }

    private function ensureForeignKeys(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        $foreignKeys = [
            ['department_id', 'departments', 'oaa_department_fk'],
            ['officer_role_id', 'roles', 'oaa_role_fk'],
            ['original_officer_id', 'users', 'oaa_original_fk'],
            ['acting_officer_id', 'users', 'oaa_acting_fk'],
            ['assigned_by', 'users', 'oaa_assigned_by_fk'],
            ['status_id', 'lookup_values', 'oaa_status_fk'],
            ['revoked_by', 'users', 'oaa_revoked_by_fk'],
        ];

        foreach ($foreignKeys as [$column, $referencedTable, $name]) {
            if (! $this->foreignKeyExists('officer_acting_assignments', $name)) {
                Schema::table('officer_acting_assignments', function (Blueprint $table) use (
                    $column,
                    $referencedTable,
                    $name
                ): void {
                    $table->foreign($column, $name)->references('id')->on($referencedTable);
                });
            }
        }

        $historyKeys = [
            ['officer_acting_assignment_id', 'officer_acting_assignments', 'oaah_assignment_fk'],
            ['department_id', 'departments', 'oaah_department_fk'],
            ['officer_role_id', 'roles', 'oaah_role_fk'],
            ['original_officer_id', 'users', 'oaah_original_fk'],
            ['acting_officer_id', 'users', 'oaah_acting_fk'],
            ['performed_by', 'users', 'oaah_performer_fk'],
            ['status_id', 'lookup_values', 'oaah_status_fk'],
        ];

        foreach ($historyKeys as [$column, $referencedTable, $name]) {
            if (! $this->foreignKeyExists('officer_acting_assignment_histories', $name)) {
                Schema::table('officer_acting_assignment_histories', function (Blueprint $table) use (
                    $column,
                    $referencedTable,
                    $name
                ): void {
                    $table->foreign($column, $name)->references('id')->on($referencedTable);
                });
            }
        }
    }

    private function foreignKeyExists(string $table, string $name): bool
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return false;
        }

        $connection = DB::connection();
        $rows = $this->inspectSchema(fn () => $connection->select(
            'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ?
               AND CONSTRAINT_TYPE = "FOREIGN KEY"',
            [$table, $name]
        ));

        return $rows !== [];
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
