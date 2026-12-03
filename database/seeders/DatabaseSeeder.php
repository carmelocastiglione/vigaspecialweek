<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleAndPermissionSeeder::class,
            FaqSeeder::class,
            ScheduleSlotSeeder::class,
            // DepartmentSeeder::class,
            // CategorySeeder::class,
            // SubjectSeeder::class,
            // ClassroomSeeder::class,
            // SchoolClassSeeder::class,
            UserSeeder::class,
            // ActivitySeeder::class,
        ]);
    }
}
