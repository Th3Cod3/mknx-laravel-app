<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->callWith(PermissionsSeeder::class, ['sync' => false]);
        $this->call(PlanSeeder::class);

        if (app()->environment('local')) {
            $this->call(UserSeeder::class);
        }
    }
}
