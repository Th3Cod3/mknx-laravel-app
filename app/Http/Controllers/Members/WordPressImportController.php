<?php

namespace App\Http\Controllers\Members;

use App\Http\Controllers\Controller;
use App\Http\Requests\Members\PreviewWordPressImportRequest;
use App\Http\Requests\Members\StoreWordPressImportRequest;
use App\Services\Auth\ImpersonationService;
use App\Services\Members\WordPressImport;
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

    public function preview(PreviewWordPressImportRequest $request, WordPressImport $import): JsonResponse
    {
        $hash = hash('sha256', $request->validated('file')->getContent());
        $result = $import->preview($request->registrations(), $hash);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function store(StoreWordPressImportRequest $request, WordPressImport $import): JsonResponse
    {
        $hash = hash('sha256', $request->validated('file')->getContent());
        $result = $import->store($request->registrations(), $hash, $request->validated('confirmation'));

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
