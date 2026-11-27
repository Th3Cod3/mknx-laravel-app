<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class PublicPageController extends Controller
{
    public function home(): Response
    {
        return Inertia::render('Welcome');
    }

    public function trialClass(): Response
    {
        return Inertia::render('Pending', ['title' => 'Trial classes']);
    }

    public function schedule(): Response
    {
        return Inertia::render('Pending', ['title' => 'Schedule']);
    }
}
