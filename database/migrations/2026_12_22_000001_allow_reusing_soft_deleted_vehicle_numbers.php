<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('vehicles')) {
            return;
        }

        Schema::table('vehicles', function (Blueprint $table) {
            if (Schema::hasIndex('vehicles', 'vehicles_vehicle_number_unique')) {
                $table->dropUnique('vehicles_vehicle_number_unique');
            }

            if (!Schema::hasIndex('vehicles', 'vehicles_vehicle_number_idx')) {
                $table->index('vehicle_number', 'vehicles_vehicle_number_idx');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('vehicles')) {
            return;
        }

        Schema::table('vehicles', function (Blueprint $table) {
            if (Schema::hasIndex('vehicles', 'vehicles_vehicle_number_idx')) {
                $table->dropIndex('vehicles_vehicle_number_idx');
            }

            if (!Schema::hasIndex('vehicles', 'vehicles_vehicle_number_unique')) {
                $table->unique('vehicle_number', 'vehicles_vehicle_number_unique');
            }
        });
    }
};
