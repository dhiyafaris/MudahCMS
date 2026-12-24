@extends('admin.layouts.app')

@section('title', $isEdit ? __('cms.users.edit_user') : __('cms.users.new_user'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ $isEdit ? __('cms.users.edit_user') : __('cms.users.new_user') }}</h1>
        </div>
        <a href="{{ route('admin.users.index') }}" class="btn btn-secondary">&larr; {{ __('cms.common.back') }}</a>
    </div>

    <div class="card" style="max-width:680px;">
        <div class="card-body">
            <form method="POST" action="{{ $isEdit ? route('admin.users.update', $user) : route('admin.users.store') }}" data-save-bar>
                @csrf
                @if($isEdit)
                    @method('PUT')
                @endif

                <div class="form-group">
                    <label class="form-label" for="name">{{ __('cms.users.name') }}</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" class="form-control" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">{{ __('cms.users.email') }}</label>
                    <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" class="form-control" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="role">{{ __('cms.users.role') }}</label>
                    <select id="role" name="role" class="form-select">
                        <option value="editor" {{ old('role', $user->role) === 'editor' ? 'selected' : '' }}>
                            {{ __('cms.roles.editor') }}
                        </option>
                        <option value="super_admin" {{ old('role', $user->role) === 'super_admin' ? 'selected' : '' }}>
                            {{ __('cms.roles.super_admin') }}
                        </option>
                    </select>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="password">{{ __('cms.users.password') }}</label>
                        <input id="password" type="password" name="password" class="form-control" {{ $isEdit ? '' : 'required' }} autocomplete="new-password">
                        @if($isEdit)
                            <span class="form-help">{{ __('cms.users.password_leave_blank') }}</span>
                        @endif
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="password_confirmation">{{ __('cms.users.password_confirm') }}</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" {{ $isEdit ? '' : 'required' }} autocomplete="new-password">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-check">
                        <input type="checkbox" name="is_active" value="1" {{ cms_ticked('is_active', $user->is_active, 'role') ? 'checked' : '' }}>
                        <span>{{ __('cms.users.is_active') }}</span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="form-label" for="current_password">{{ __('cms.users.own_password') }}</label>
                    <input id="current_password" type="password" name="current_password" class="form-control" autocomplete="current-password">
                    <span class="form-help">{{ $isEdit ? __('cms.users.own_password_help_edit') : __('cms.users.own_password_help_new') }}</span>
                </div>

                <button type="submit" class="btn btn-primary">
                    {{ $isEdit ? __('cms.common.save') : __('cms.common.create') }}
                </button>
            </form>
        </div>
    </div>

    @if($isEdit && auth()->id() !== $user->id && $user->hasTwoFactorEnabled())
        <div class="card" id="reset-2fa" style="max-width:680px;margin-top:20px;">
            <div class="card-header">
                <h2 class="card-title">{!! cms_icon('lock', 16) !!} {{ __('cms.users.reset_2fa_title') }}</h2>
            </div>
            <div class="card-body">
                <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.users.reset_2fa_desc') }}</p>
                <form method="POST" action="{{ route('admin.users.reset-2fa', $user) }}" data-confirm="{{ __('cms.users.reset_2fa_confirm') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                    @csrf
                    <div style="flex:1;min-width:220px;">
                        <label class="form-label" for="admin_password">{{ __('cms.security.confirm_password_label') }}</label>
                        <input id="admin_password" type="password" name="admin_password" class="form-control" autocomplete="current-password" required>
                    </div>
                    <button type="submit" class="btn btn-danger-outline">{{ __('cms.users.reset_2fa_btn') }}</button>
                </form>
            </div>
        </div>
    @endif
@endsection
