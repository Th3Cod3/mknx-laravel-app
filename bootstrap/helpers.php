<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

function role(): object
{
    return new class
    {
        public function __get(string $name): mixed
        {
            $user = Auth::user();
            if ($user === null) {
                return null;
            }

            // return $user->can($name);
            return true;
        }
    };
}

/** @return string */
function trans_fb(string $key, string $fallback, array $replace = [], ?string $locale = null): string
{
    $trans = __($key, $replace, $locale);

    return $trans === $key ? $fallback : $trans;
}

function requiredAuthUser(): User
{
    $user = Auth::user();
    assert($user instanceof User, 'User must be authenticated');

    return $user;
}

function userCan(string $permission): bool
{
    $can = role()->{$permission};

    if ($can === null) {
        $can = false;
        if (Auth::user()) {
            Log::notice("{$permission} doesn't exits");
        }
    }

    return $can;
}
