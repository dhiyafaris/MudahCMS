@extends('admin.layouts.app')

@section('title', __('cms.profile.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.profile.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.profile.subtitle') }}</p>
        </div>
    </div>

    <div class="card" style="max-width:680px;">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.profile.update') }}">
                @csrf
                @method('PUT')

                <div class="form-group">
                    <label class="form-label" for="name">{{ __('cms.users.name') }}</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" class="form-control" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">{{ __('cms.users.email') }}</label>
                    <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" class="form-control" required>
                </div>

                <hr style="border:none;border-top:1px solid var(--border-soft);margin:24px 0;">

                <div class="form-group">
                    <label class="form-label" for="current_password">{{ __('cms.profile.current_password') }}</label>
                    <input id="current_password" type="password" name="current_password" class="form-control" autocomplete="current-password">
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="password">{{ __('cms.profile.new_password') }}</label>
                        <input id="password" type="password" name="password" class="form-control" autocomplete="new-password">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="password_confirmation">{{ __('cms.users.password_confirm') }}</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">{{ __('cms.common.save') }}</button>
            </form>
        </div>
    </div>
@endsection
