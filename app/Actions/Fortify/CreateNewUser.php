<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Members\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param array<string, string> $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(requireUniqueEmail: false),
            'password' => $this->passwordRules(),
        ])->validate();

        $email = Str::lower($input['email']);
        if (User::query()->where('email', $email)->exists()) {
            Person::firstOrCreate(
                [
                    'first_name' => $input['first_name'],
                    'last_name' => $input['last_name'],
                    'email' => $email,
                    'identity_review_status' => 'pending',
                ],
                [
                    'type' => 'member',
                    'provisional_email' => 'pending-' . Str::uuid() . '@invalid.local',
                ],
            );

            throw ValidationException::withMessages([
                'email' => 'An account already uses this email. Sign in or contact staff to review your identity.',
            ]);
        }

        return DB::transaction(function () use ($input, $email): User {
            $duplicate = Person::query()->where('email', $email)->exists();
            $person = Person::create([
                'first_name' => $input['first_name'],
                'last_name' => $input['last_name'],
                'email' => $email,
                'provisional_email' => $duplicate ? 'pending-' . Str::uuid() . '@invalid.local' : null,
                'identity_review_status' => $duplicate ? 'pending' : 'clear',
                'type' => 'member',
            ]);

            return User::create([
                'email' => $email,
                'password' => $input['password'],
                'person_id' => $person->id,
            ]);
        });
    }
}
