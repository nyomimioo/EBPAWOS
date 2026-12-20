<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Support\Database\IrreversibleMigrationPolicy;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_form_schemas', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id')->unique('rfs_request_type_uq');
            $table->timestamps();

            $table->foreign('request_type_id')
                ->references('id')
                ->on('request_types')
                ->restrictOnDelete();
        });

        Schema::create('request_form_schema_versions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_form_schema_id');
            $table->unsignedInteger('version_number');
            $table->string('status', 16)->default('DRAFT');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['request_form_schema_id', 'version_number'],
                'rfsv_schema_version_uq'
            );
            $table->index(
                ['request_form_schema_id', 'status'],
                'rfsv_schema_status_idx'
            );
            $table->foreign('request_form_schema_id')
                ->references('id')
                ->on('request_form_schemas')
                ->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('published_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('request_form_fields', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_form_schema_version_id');
            $table->string('field_key', 80);
            $table->string('label', 150);
            $table->string('field_type', 32);
            $table->unsignedInteger('sort_order');
            $table->boolean('is_required')->default(false);
            $table->boolean('is_conditionable')->default(false);
            $table->string('source', 16)->default('INPUT');
            $table->string('calculator_key', 100)->nullable();
            $table->json('validation_config')->nullable();
            $table->timestamps();

            $table->unique(
                ['request_form_schema_version_id', 'field_key'],
                'rff_version_key_uq'
            );
            $table->unique(
                ['request_form_schema_version_id', 'sort_order'],
                'rff_version_order_uq'
            );
            $table->foreign('request_form_schema_version_id')
                ->references('id')
                ->on('request_form_schema_versions')
                ->restrictOnDelete();
        });

        Schema::create('request_form_field_options', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_form_field_id');
            $table->string('option_value', 100);
            $table->string('label', 150);
            $table->unsignedInteger('sort_order');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(
                ['request_form_field_id', 'option_value'],
                'rffo_field_value_uq'
            );
            $table->unique(
                ['request_form_field_id', 'sort_order'],
                'rffo_field_order_uq'
            );
            $table->foreign('request_form_field_id')
                ->references('id')
                ->on('request_form_fields')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        IrreversibleMigrationPolicy::refuse(
            '2026_12_20_080000_create_request_form_schema_tables',
            'rollback would delete user-authored form definitions, published schema versions, field options, and historical schema references.'
        );
    }
};
