<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('positions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('department_id');
            $table->string('position_name', 150);
            $table->text('description')->nullable();

            $table->boolean('is_active')->default(true);
            $table->dateTime('deactivated_at')->nullable();
            $table->text('deactivation_reason')->nullable();

            $table->timestamps();

            $table->unique(
                ['department_id', 'position_name'],
                'positions_department_name_unique'
            );

            $table->index('is_active');

            $table->foreign('department_id', 'positions_department_fk')
                ->references('id')
                ->on('departments')
                ->restrictOnDelete();
        });

        Schema::create('position_role', function (Blueprint $table) {
            $table->unsignedBigInteger('position_id');
            $table->unsignedInteger('role_id');

            $table->dateTime('assigned_at')->nullable();

            $table->primary(['position_id', 'role_id']);

            $table->index('role_id');

            $table->foreign('position_id', 'position_role_position_fk')
                ->references('id')
                ->on('positions')
                ->restrictOnDelete();

            $table->foreign('role_id', 'position_role_role_fk')
                ->references('id')
                ->on('roles')
                ->restrictOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('position_id')->nullable()->after('department_id');

            $table->index('position_id');

            $table->foreign('position_id', 'users_position_fk')
                ->references('id')
                ->on('positions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign('users_position_fk');
            $table->dropIndex('users_position_id_index');
            $table->dropColumn('position_id');
        });

        Schema::dropIfExists('position_role');
        Schema::dropIfExists('positions');
    }
};
