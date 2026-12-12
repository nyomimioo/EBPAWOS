<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_email_unique');
            $table->renameColumn('email', 'personal_email');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('personal_email', 255)->change();
            $table->unique('personal_email');

            $table->dropColumn([
                'email_verified_at',
                'remember_token',
            ]);

            $table->string('name', 150)->change();

            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedInteger('account_status_id')->nullable();
            $table->unsignedInteger('onboarding_status_id');

            $table->string('employee_number', 50)->unique();
            $table->string('company_email', 255)->nullable()->unique();
            $table->string('profile_image_path')->nullable();

            $table->boolean('must_change_password')->default(true);

            $table->unsignedBigInteger('registered_by')->nullable();
            $table->unsignedBigInteger('company_email_recorded_by')->nullable();
            $table->dateTime('company_email_recorded_at')->nullable();

            $table->index('department_id');
            $table->index('account_status_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_department_id_index');
            $table->dropIndex('users_account_status_id_index');

            $table->dropUnique('users_employee_number_unique');
            $table->dropUnique('users_company_email_unique');
            $table->dropUnique('users_personal_email_unique');

            $table->dropColumn([
                'department_id',
                'account_status_id',
                'onboarding_status_id',
                'employee_number',
                'company_email',
                'profile_image_path',
                'must_change_password',
                'registered_by',
                'company_email_recorded_by',
                'company_email_recorded_at',
            ]);

            $table->string('name', 255)->change();
            $table->renameColumn('personal_email', 'email');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email', 255)->change();
            $table->unique('email');

            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
        });
    }
};
