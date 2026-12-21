<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hod_senior_surveyors', function (Blueprint $table) {
            if (!Schema::hasColumn('hod_senior_surveyors', 'company_id')) {
                $table->unsignedBigInteger('company_id')->nullable()->after('hod_member_id');
            }
            if (!Schema::hasColumn('hod_senior_surveyors', 'company_name')) {
                $table->string('company_name')->nullable()->after('company_id');
            }
            if (!Schema::hasColumn('hod_senior_surveyors', 'name')) {
                $table->string('name')->nullable()->after('company_name');
            }
            if (!Schema::hasColumn('hod_senior_surveyors', 'username')) {
                $table->string('username')->nullable()->after('name');
            }
            if (!Schema::hasColumn('hod_senior_surveyors', 'email')) {
                $table->string('email')->nullable()->after('username');
            }
            if (!Schema::hasColumn('hod_senior_surveyors', 'phone')) {
                $table->string('phone')->nullable()->after('email');
            }
            if (!Schema::hasColumn('hod_senior_surveyors', 'role')) {
                $table->string('role')->default('Senior Surveyor / Survey Man')->after('phone');
            }
            if (!Schema::hasColumn('hod_senior_surveyors', 'status')) {
                $table->unsignedTinyInteger('status')->default(1)->after('role');
            }
            if (!Schema::hasColumn('hod_senior_surveyors', 'member_created_at')) {
                $table->timestamp('member_created_at')->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hod_senior_surveyors', function (Blueprint $table) {
            $columns = [
                'company_id',
                'company_name',
                'name',
                'username',
                'email',
                'phone',
                'role',
                'status',
                'member_created_at',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('hod_senior_surveyors', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
