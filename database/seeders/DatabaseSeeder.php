<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Database\Seeders\Construction\FoundationSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run()
    {
        $this->call([
            SuperAdminSeeder::class,
            RoleSeeder::class,
            PermissionSeeder::class,
            SuperAdminPermissionSeeder::class,
            FoundationSeeder::class,
            MemberSeeder::class,
            AttendancePermissionSeeder::class,
            FuelPermissionSeeder::class,
            DrawingApprovalAssignPermissionSeeder::class,
            NotificationEventSeeder::class,
            NotificationPermissionSeeder::class,
        ]);
    }
}
