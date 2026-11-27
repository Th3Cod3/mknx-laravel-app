<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationService
{
    public const string SESSION_KEY = 'impersonation.admin_id';

    public function start(Request $request, User $target): void
    {
        abort_if($request->session()->has(self::SESSION_KEY), 409, 'Already impersonating a user.');
        $admin = requiredAuthUser();

        activity()->causedBy($admin)->performedOn($target)
            ->event('impersonation.started')->log('Admin started user impersonation.');

        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        Auth::login($target);
        $request->session()->put(self::SESSION_KEY, $admin->id);
        $request->session()->regenerateToken();
    }

    public function stop(Request $request): bool
    {
        $adminId = $request->session()->get(self::SESSION_KEY);
        abort_unless(is_string($adminId), 409, 'Not impersonating a user.');
        $admin = User::query()->where('id', $adminId)->first();
        $target = requiredAuthUser();

        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (!$admin || !$admin->hasRole('admin') || !$admin->hasVerifiedEmail()) {
            return false;
        }

        Auth::login($admin);
        activity()->causedBy($admin)->performedOn($target)
            ->event('impersonation.stopped')->log('Admin stopped user impersonation.');

        return true;
    }
}
