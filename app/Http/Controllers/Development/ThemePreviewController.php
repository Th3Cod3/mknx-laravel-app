<?php

namespace App\Http\Controllers\Development;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class ThemePreviewController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('development/ThemePreview');
    }
}
