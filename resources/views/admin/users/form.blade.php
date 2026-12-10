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
            <form method="POST" action="{{ $isEdit ? route('admin.users.update', $user) : route('admin.users.store') }}">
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
                        <input type="checkbox" name="is_active" value="1" {{ old('is_active', $user->is_active) ? 'checked' : '' }}>
                        <span>{{ __('cms.users.is_active') }}</span>
                    </label>
                </div>

                <button type="submit" class="btn btn-primary">
                    {{ $isEdit ? __('cms.common.save') : __('cms.common.create') }}
                </button>
            </form>
        </div>
    </div>
@endsection
