<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiApiToken;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\NotificationService;
use App\Support\Security\PasswordCheck;
use App\Support\Security\PasswordPolicy;
use App\Support\Security\SessionList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'role' => ['required', Rule::in([User::ROLE_SUPER_ADMIN, User::ROLE_EDITOR])],
            'password' => ['required', ...PasswordPolicy::rules()],
            'is_active' => ['nullable', 'boolean'],
            'current_password' => ['nullable', 'string'],
        ]);

        $isSuperAdmin = $validated['role'] === User::ROLE_SUPER_ADMIN;
        if ($isSuperAdmin && $refused = $this->refusedWithoutOwnPassword($request)) {
            return $refused;
        }

        $created = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'password' => $validated['password'],
            'is_active' => $request->boolean('is_active'),
        ]);

        SecurityLog::record('user_created', 'info', $request->user(), $request->user()?->email, "Created user {$created->email} ({$created->role}).");
        if ($isSuperAdmin) {
            NotificationService::notifySecurityAlert(__('cms.mail.alert_super_admin_added'), __('cms.mail.alert_super_admin_added_body', ['admin' => $request->user()->email, 'user' => $created->email]));
        }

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
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in([User::ROLE_SUPER_ADMIN, User::ROLE_EDITOR])],
            'password' => ['nullable', ...PasswordPolicy::rules()],
            'is_active' => ['nullable', 'boolean'],
            'current_password' => ['nullable', 'string'],
        ]);

        $isActive = $request->boolean('is_active');
        $isSelf = $request->user()->id === $user->id;

        if ($isSelf && (! $isActive || $validated['role'] !== User::ROLE_SUPER_ADMIN)) {
            return back()
                ->withInput($request->except(['current_password', 'password', 'password_confirmation']))
                ->withErrors(['role' => __('cms.users.cannot_deactivate_self')]);
        }

        $signInChanges = array_keys(array_filter([
            'email' => $validated['email'] !== strtolower((string) $user->email),
            'password' => ! empty($validated['password']),
            'role' => $validated['role'] !== $user->role,
            'is_active' => $isActive && ! $user->is_active,
        ]));
        if ($signInChanges !== [] && $refused = $this->refusedWithoutOwnPassword($request)) {
            return $refused;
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
        DB::transaction(function () use ($user, $updateData): void {
            $user->update($updateData);
            if (isset($updateData['password'])) {
                AiApiToken::revokeAllFor($user);
            }
        });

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
            SecurityLog::record('user_updated', 'warning', $request->user(), $request->user()?->email, "Updated user {$user->email}: ".implode('; ', $changes).'.');
        }
        if ($signInChanges !== []) {
            NotificationService::notifySecurityAlert(__('cms.mail.alert_account_changed'), __('cms.mail.alert_account_changed_body', [
                'admin' => $request->user()->email,
                'user' => $before['email'],
                'changes' => implode(', ', array_map(fn (string $field) => __('cms.users.'.$field), $signInChanges)),
            ]));
        }

        return redirect()
            ->route('admin.users.index')
            ->with('success', __('cms.users.updated'));
    }

    /**
     * Adding a Super Admin, or changing how an account signs in, needs the Super Admin's own password:
     * a few minutes at an open session must not turn into an account of one's own.
     */
    private function refusedWithoutOwnPassword(Request $request): ?RedirectResponse
    {
        $password = (string) $request->input('current_password', '');
        $error = $password === '' ? __('cms.users.own_password_needed') : PasswordCheck::error($request->user(), $password);

        return $error === null ? null : back()
            ->withInput($request->except(['current_password', 'password', 'password_confirmation']))
            ->withErrors(['current_password' => $error]);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->id === $user->id) {
            return back()->withErrors(['user' => __('cms.users.cannot_delete_self')]);
        }

        $deletedEmail = $user->email;
        $user->delete();

        SecurityLog::record('user_deleted', 'warning', $request->user(), $request->user()?->email, "Deleted user {$deletedEmail}.");

        return redirect()
            ->route('admin.users.index')
            ->with('success', __('cms.users.deleted'));
    }

    /**
     * A Super Admin can clear another account's 2FA (lost phone). Needs the Super Admin's own
     * password, signs the account out everywhere, and is logged and alerted.
     */
    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        $admin = $request->user();
        if ($admin->id === $user->id) {
            return back()->withErrors(['admin_password' => __('cms.users.reset_2fa_self')]);
        }

        if ($error = PasswordCheck::error($admin, (string) $request->input('admin_password', ''))) {
            return back()->withErrors(['admin_password' => $error]);
        }

        $oldMethod = (string) $user->two_factor_method;
        $user->clearTwoFactor();
        $user->setRememberToken(Str::random(60));
        $user->save();
        SessionList::endAllFor($user);

        SecurityLog::record('2fa_reset_by_admin', 'warning', $admin, $admin->email, "Reset 2FA ({$oldMethod}) for {$user->email} and signed them out.");
        NotificationService::notifySecurityAlert(__('cms.mail.alert_2fa_reset'), __('cms.mail.alert_2fa_reset_body', ['admin' => $admin->email, 'user' => $user->email]));

        return redirect()
            ->route('admin.users.edit', $user)
            ->with('success', __('cms.users.reset_2fa_done'));
    }
}
