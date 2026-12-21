<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('workflow_rule_conditions')) {
            throw new RuntimeException(
                'The workflow_rule_conditions table must exist before adding condition value sets.'
            );
        }

        if (Schema::hasColumn('workflow_rule_conditions', 'condition_values')) {
            $type = Schema::getColumnType('workflow_rule_conditions', 'condition_values');
            if (! in_array($type, ['json', 'text'], true)) {
                throw new RuntimeException(
                    "workflow_rule_conditions.condition_values has incompatible type '{$type}'; expected JSON or text."
                );
            }

            return;
        }

        Schema::table('workflow_rule_conditions', function (Blueprint $table): void {
            $table->json('condition_values')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException(
            'This migration is intentionally irreversible because rollback would delete configured workflow condition values.'
        );
    }
};
