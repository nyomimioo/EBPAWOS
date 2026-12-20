<?php

use App\Support\Database\IrreversibleMigrationPolicy;
use App\Support\Workflow\WorkflowMigration100Recovery;
use App\Support\Workflow\WorkflowMigration100RecoveryPlanner;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new WorkflowMigration100Recovery(
            new WorkflowMigration100RecoveryPlanner
        ))->run();
    }

    /**
     * This migration is intentionally irreversible after any route, condition,
     * schema-pin, or workflow-association data has been written.
     */
    public function down(): void
    {
        IrreversibleMigrationPolicy::refuse(
            '2026_12_20_100000_add_workflow_approval_routes_and_form_schema_pins',
            'rollback would delete route configurations, condition groups, schema pins, and historical workflow associations.'
        );
    }
};
