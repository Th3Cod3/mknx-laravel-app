<?php

namespace App\Http\Controllers\Members;

use App\Http\Controllers\Controller;
use App\Http\Requests\Members\PreviewWordPressImportRequest;
use App\Services\Auth\ImpersonationService;
use App\Services\Members\WordPressImportPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class WordPressImportController extends Controller
{
    public function index(): InertiaResponse
    {
        abort_if(session()->has(ImpersonationService::SESSION_KEY), Response::HTTP_FORBIDDEN);

        return Inertia::render('members/WordPressImport');
    }

    public function preview(PreviewWordPressImportRequest $request, WordPressImportPreview $preview): JsonResponse
    {
        return response()->json($preview->compare($request->registrations()))
            ->header('Cache-Control', 'private, no-store');
    }
}
