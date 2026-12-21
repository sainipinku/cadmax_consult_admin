<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hod_departments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('super_admin_id');
            $table->unsignedBigInteger('member_id');
            $table->string('department');
            $table->string('designation')->nullable();
            $table->json('permissions')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'member_id']);
            $table->index(['company_id', 'department']);
        });

        Schema::create('hod_senior_surveyors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('hod_member_id');
            $table->unsignedBigInteger('senior_surveyor_member_id');
            $table->timestamps();

            $table->unique(['hod_member_id', 'senior_surveyor_member_id'], 'hod_senior_unique');
            $table->index('senior_surveyor_member_id');
        });

        Schema::create('hod_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('actor_super_admin_id');
            $table->unsignedBigInteger('hod_member_id')->nullable();
            $table->string('action');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hod_activity_logs');
        Schema::dropIfExists('hod_senior_surveyors');
        Schema::dropIfExists('hod_departments');
    }
};
