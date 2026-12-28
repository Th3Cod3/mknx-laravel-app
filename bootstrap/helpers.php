<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;

function role(): object
{
    return new class {
        public function __get(string $name): mixed
        {
            $user = Auth::user();
            if ($user === null) {
                return null;
            }

            return $user->can($name);
        }
    };
}

/**
 * @param array<string, mixed> $replace
 */
function trans_fb(string $key, string $fallback, array $replace = [], ?string $locale = null): string
{
    $trans = __($key, $replace, $locale);

    if (!is_string($trans)) {
        return $fallback;
    }

    return $trans === $key ? $fallback : $trans;
}

function requiredAuthUser(): User
{
    $user = Auth::user();
    abort_unless($user instanceof User, 401);

    return $user;
}

function userCan(string $permission): bool
{
    return Auth::user()?->can($permission) === true;
}
