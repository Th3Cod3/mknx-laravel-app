<?php

namespace Database\Seeders;

use App\Models\Members\Person;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $user = User::query()->firstOrCreate([
            'email' => 'yefri@th3cod3.com',
        ], [
            'password' => 'password',
            'email_verified_at' => now(),
        ]);

        if ($user->person_id === null) {
            $person = Person::create([
                'first_name' => 'Yefri', 'last_name' => 'Gonzalez', 'email' => $user->email, 'type' => 'member',
            ]);
            $user->person()->associate($person);
            $user->save();
        }

        $user->assignRole('admin');

        $user = User::query()->firstOrCreate([
            'email' => 'test@th3cod3.com',
        ], [
            'password' => 'password',
            'email_verified_at' => now(),
        ]);
    }
}
