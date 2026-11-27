<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ImpersonationIndexRequest;
use App\Http\Requests\Auth\StoreImpersonationRequest;
use App\Http\Resources\Auth\ImpersonationUserResource;
use App\Models\Auth\Role;
use App\Models\Members\Person;
use App\Models\User;
use App\Services\Auth\ImpersonationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ImpersonationController extends Controller
{
    public function index(ImpersonationIndexRequest $request): Response
    {
        $search = trim((string) $request->validated('search', ''));
        $user = requiredAuthUser();

        $users = User::query()->with('person')
            ->where('id', '!=', $user->id)
            ->whereDoesntHave('roles', function (Builder $query): void {
                /** @var Builder<Role> $query */
                $query->whereIn('name', ['admin', 'developer']);
            })
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('email', 'like', "%{$search}%")
                    ->orWhereHas('person', function (Builder $query) use ($search): void {
                        /** @var Builder<Person> $query */
                        $query->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    });
            }))
            ->orderBy('email')->orderBy('id')->paginate(20)->withQueryString();

        return Inertia::render('auth/Impersonation', [
            'users' => ImpersonationUserResource::collection($users),
            'filters' => ['search' => $search],
        ]);
    }

    public function store(StoreImpersonationRequest $request, ImpersonationService $impersonation): RedirectResponse
    {
        $user = User::query()->findOrFail($request->validated('user_id'));
        Gate::authorize('impersonate', $user);

        $impersonation->start($request, $user);
        Inertia::clearHistory();

        return redirect()->route('dashboard');
    }

    public function destroy(Request $request, ImpersonationService $impersonation): RedirectResponse
    {
        $restored = $impersonation->stop($request);
        Inertia::clearHistory();

        return redirect()->route($restored ? 'impersonation.index' : 'login');
    }
}
