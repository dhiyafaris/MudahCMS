@extends('admin.layouts.app')

@section('title', __('cms.studio.themes_title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.studio.themes_title') }}</h1>
            <p class="page-subtitle">{{ __('cms.studio.themes_subtitle') }}</p>
        </div>
        <a href="{{ route('admin.design.customize') }}" class="btn btn-secondary">
            {{ __('cms.nav.design') }}
        </a>
    </div>

    @include('admin.extensions._replace_pending', ['kind' => 'theme'])

    <div class="form-grid" style="margin-bottom:24px;">
        <div class="card" style="margin-bottom:0;">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.studio.duplicate_heading') }}</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.themes.duplicate') }}">
                    @csrf
                    <div class="form-group">
                        <label class="form-label" for="source_slug">Clone From</label>
                        <select id="source_slug" name="source_slug" class="form-select">
                            @foreach($themes as $slug => $meta)
                                <option value="{{ $slug }}">{{ $meta['name'] }} ({{ $slug }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="new_name">New Theme Name</label>
                        <input id="new_name" type="text" name="new_name" value="{{ old('new_name') }}" class="form-control" placeholder="e.g. Clinic Harmony Theme" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="new_slug">Folder Slug</label>
                        <input id="new_slug" type="text" name="new_slug" value="{{ old('new_slug') }}" class="form-control" placeholder="e.g. clinic-harmony" required>
                        <span class="form-help">Letters, numbers, dashes only. Created at <code>themes/&lt;slug&gt;/</code>.</span>
                    </div>
                    <button type="submit" class="btn btn-primary">+ Create Safe Theme</button>
                </form>
            </div>
        </div>

        <div class="card" style="margin-bottom:0;">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.studio.upload_theme_heading') }}</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.themes.upload') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="form-group">
                        <label class="form-label" for="theme_zip">Theme ZIP Package</label>
                        <input id="theme_zip" type="file" name="theme_zip" accept=".zip" class="form-control" required>
                        <span class="form-help">{{ __('cms.studio.upload_theme_help') }}</span>
                    </div>
                    <button type="submit" class="btn btn-secondary">Scan &amp; Install Theme ZIP</button>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Installed Zero-PHP Themes ({{ count($themes) }})</h2>
        </div>
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Theme</th>
                        <th>Security Status</th>
                        <th>{{ __('cms.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($themes as $slug => $theme)
                        <tr>
                            <td>
                                <strong>{{ $theme['name'] }}</strong>
                                <span style="color:var(--text-muted);font-size:13px;">v{{ $theme['version'] }}</span>
                                <div style="font-size:13px;color:var(--text-muted);">
                                    <code>themes/{{ $slug }}</code>
                                    @if($theme['description'])
                                        &middot; {{ $theme['description'] }}
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if($theme['is_active'])
                                    <span class="badge badge-primary">{{ __('cms.studio.active_badge') }}</span>
                                @endif
                                @if($theme['is_valid'])
                                    <span class="badge badge-success">{{ __('cms.studio.safe_badge') }}</span>
                                    @if($templateWarnings[$slug] ?? [])
                                        <span class="badge badge-warning">{{ __('cms.studio.check_badge') }}</span>
                                        <ul style="margin:6px 0 0;padding-left:18px;font-size:13px;color:#78350f;">
                                            @foreach($templateWarnings[$slug] as $warning)
                                                <li>{{ $warning }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                @else
                                    <span class="badge badge-warning">{{ __('cms.studio.invalid_badge') }}</span>
                                    <ul style="margin:6px 0 0;padding-left:18px;font-size:13px;color:var(--danger);">
                                        @foreach($theme['errors'] as $err)
                                            <li>{{ $err }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                            <td>
                                <div class="btn-group">
                                    @if(! $theme['is_active'] && $theme['is_valid'])
                                        <form method="POST" action="{{ route('admin.themes.activate', $slug) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-primary btn-sm">{{ __('cms.studio.activate_theme') }}</button>
                                        </form>
                                    @endif
                                    <a href="{{ route('admin.themes.editor', $slug) }}" class="btn btn-secondary btn-sm">
                                        {{ __('cms.studio.open_editor') }}
                                    </a>
                                    @include('admin.extensions._restore_button', ['kind' => 'theme'])
                                    @if($slug !== 'starter' && ! $theme['is_active'])
                                        <form method="POST" action="{{ route('admin.themes.destroy', $slug) }}" data-confirm="{{ __('cms.common.confirm_delete') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.common.delete') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
