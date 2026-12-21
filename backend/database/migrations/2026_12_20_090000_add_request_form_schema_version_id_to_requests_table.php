<?php

use Illuminate\Database\Migrations\Migration;
use App\Support\Database\IrreversibleMigrationPolicy;
use App\Support\Database\RequestFormSchemaMigrationRecovery;

return new class extends Migration
{
    public function up(): void
    {
        (new RequestFormSchemaMigrationRecovery)->ensureRequestSchemaPin();
    }

    public function down(): void
    {
        IrreversibleMigrationPolicy::refuse(
            '2026_12_20_090000_add_request_form_schema_version_id_to_requests_table',
            'rollback would erase the Form Schema Version pin from existing request history.'
        );
    }
};
