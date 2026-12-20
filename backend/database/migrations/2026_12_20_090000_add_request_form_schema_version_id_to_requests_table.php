<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Support\Database\IrreversibleMigrationPolicy;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests', function (Blueprint $table): void {
            $table->unsignedInteger('request_form_schema_version_id')->nullable();
            $table->index(
                'request_form_schema_version_id',
                'requests_rfs_version_index'
            );
            $table->foreign(
                'request_form_schema_version_id',
                'requests_rfs_version_fk'
            )
                ->references('id')
                ->on('request_form_schema_versions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        IrreversibleMigrationPolicy::refuse(
            '2026_12_20_090000_add_request_form_schema_version_id_to_requests_table',
            'rollback would erase the Form Schema Version pin from existing request history.'
        );
    }
};
