<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

class SettingsController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        return redirect()->route('profile.edit');
    }
}
