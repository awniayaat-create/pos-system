<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\Audit;
use App\Core\Permissions\Roles;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $users = User::query()
            ->when($request->string('q')->toString(), fn ($q, $term) => $q->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (User $u) => [
                ...$u->only(['id', 'name', 'email', 'role', 'is_active', 'locale']),
                'has_pin' => $u->pin !== null,
            ]);

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'roles' => $this->assignableRoles($request->user()),
            'filters' => $request->only('q'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $user = User::create($data);
        Audit::log('user.created', $user, ['role' => $user->role]);

        return back()->with('success', __('User saved.'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_if($user->isOwner() && ! $request->user()->isOwner(), 403);

        $data = $this->validated($request, $user);
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }
        if (blank($data['pin'] ?? null)) {
            unset($data['pin']);
        }
        if ($user->is($request->user())) {
            unset($data['role'], $data['is_active']); // nobody locks themselves out
        }

        $user->update($data);
        Audit::log('user.updated', $user, ['changes' => array_keys($user->getChanges())]);

        return back()->with('success', __('User saved.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8'],
            'pin' => ['nullable', 'digits_between:4,8'],
            'role' => ['required', Rule::in($this->assignableRoles($request->user()))],
            'is_active' => ['boolean'],
            'locale' => ['nullable', Rule::in(array_keys(config('pos.locales')))],
        ]);
    }

    /** @return list<string> Only an owner can make another owner. */
    private function assignableRoles(User $actor): array
    {
        return $actor->isOwner() ? Roles::ALL : Roles::CONFIGURABLE;
    }
}
