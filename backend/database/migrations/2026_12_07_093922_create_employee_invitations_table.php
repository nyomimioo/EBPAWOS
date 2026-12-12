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
        Schema::create('employee_invitations', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('user_id');
            $table->string('token_hash', 255)->unique();
            $table->string('recipient_email', 255);
            $table->unsignedBigInteger('sent_by')->nullable();
            $table->unsignedInteger('invitation_status_id');
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('activated_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('invitation_status_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employee_invitations');
    }
};
