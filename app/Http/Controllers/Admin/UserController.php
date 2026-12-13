<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Security\PasswordPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        $users = User::query()
            ->orderByRaw("CASE WHEN role = 'super_admin' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        return view('admin.users.index', [
            'users' => $users,
        ]);
    }

    public function create(): View
    {
        return view('admin.users.form', [
            'user' => new User([
                'role' => User::ROLE_EDITOR,
                'is_active' => true,
            ]),
            'isEdit' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'role' => ['required', Rule::in([User::ROLE_SUPER_ADMIN, User::ROLE_EDITOR])],
            'password' => ['required', ...PasswordPolicy::rules()],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $created = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'password' => $validated['password'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        \App\Models\SecurityLog::record('user_created', 'info', $request->user(), $request->user()?->email, "Created user {$created->email} ({$created->role}).");

        return redirect()
            ->route('admin.users.index')
            ->with('success', __('cms.users.created'));
    }

    public function edit(User $user): View
    {
        return view('admin.users.form', [
            'user' => $user,
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in([User::ROLE_SUPER_ADMIN, User::ROLE_EDITOR])],
            'password' => ['nullable', ...PasswordPolicy::rules()],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $isActive = $request->boolean('is_active');
        $isSelf = $request->user()->id === $user->id;

        if ($isSelf && (! $isActive || $validated['role'] !== User::ROLE_SUPER_ADMIN)) {
            return back()
                ->withInput()
                ->withErrors(['role' => __('cms.users.cannot_deactivate_self')]);
        }

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'is_active' => $isActive,
        ];

        if (! empty($validated['password'])) {
            $updateData['password'] = $validated['password'];
        }

        $before = $user->only(['email', 'role', 'is_active']);
        $user->update($updateData);

        $changes = [];
        foreach ($before as $field => $old) {
            $new = $user->{$field};
            if ($old != $new) {
                $changes[] = $field.': '.var_export($old, true).' -> '.var_export($new, true);
            }
        }
        if (! empty($validated['password'])) {
            $changes[] = 'password reset';
        }
        if ($changes !== []) {
            \App\Models\SecurityLog::record('user_updated', 'warning', $request->user(), $request->user()?->email, "Updated user {$user->email}: ".implode('; ', $changes).'.');
        }

        return redirect()
            ->route('admin.users.index')
            ->with('success', __('cms.users.updated'));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->id === $user->id) {
            return back()->withErrors(['user' => __('cms.users.cannot_delete_self')]);
        }

        $deletedEmail = $user->email;
        $user->delete();

        \App\Models\SecurityLog::record('user_deleted', 'warning', $request->user(), $request->user()?->email, "Deleted user {$deletedEmail}.");

        return redirect()
            ->route('admin.users.index')
            ->with('success', __('cms.users.deleted'));
    }
}
