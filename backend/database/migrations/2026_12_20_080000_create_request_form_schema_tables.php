<?php

use Illuminate\Database\Migrations\Migration;
use App\Support\Database\IrreversibleMigrationPolicy;
use App\Support\Database\RequestFormSchemaMigrationRecovery;

return new class extends Migration
{
    public function up(): void
    {
        (new RequestFormSchemaMigrationRecovery)->ensureFormSchemaTables();
    }

    public function down(): void
    {
        IrreversibleMigrationPolicy::refuse(
            '2026_12_20_080000_create_request_form_schema_tables',
            'rollback would delete user-authored form definitions, published schema versions, field options, and historical schema references.'
        );
    }
};
