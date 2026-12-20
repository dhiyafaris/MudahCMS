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
        <div class="card" id="duplicate" style="margin-bottom:0;">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.studio.duplicate_heading') }}</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.themes.duplicate') }}">
                    @csrf
                    <div class="form-group">
                        <label class="form-label" for="source_slug">{{ __('cms.studio.clone_from') }}</label>
                        <select id="source_slug" name="source_slug" class="form-select">
                            @foreach($themes as $slug => $meta)
                                <option value="{{ $slug }}" @selected(old('source_slug', request('duplicate', 'starter')) === $slug)>{{ $meta['name'] }} ({{ $slug }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="new_name">{{ __('cms.studio.new_theme_name') }}</label>
                        <input id="new_name" type="text" name="new_name" value="{{ old('new_name') }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => 'Clinic Harmony Theme']) }}" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="new_slug">{{ __('cms.studio.folder_slug') }}</label>
                        <input id="new_slug" type="text" name="new_slug" value="{{ old('new_slug') }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => 'clinic-harmony']) }}" required>
                        <span class="form-help">{!! __('cms.studio.theme_slug_help', ['path' => '<code>themes/&lt;slug&gt;/</code>']) !!}</span>
                    </div>
                    <button type="submit" class="btn btn-primary">+ {{ __('cms.studio.create_theme_btn') }}</button>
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
                        <label class="form-label" for="theme_zip">{{ __('cms.studio.theme_zip_label') }}</label>
                        <input id="theme_zip" type="file" name="theme_zip" accept=".zip" class="form-control" required>
                        <span class="form-help">{{ __('cms.studio.upload_theme_help') }}</span>
                    </div>
                    <button type="submit" class="btn btn-secondary">{{ __('cms.studio.install_theme_zip') }}</button>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.studio.installed_themes', ['count' => count($themes)]) }}</h2>
        </div>
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>{{ __('cms.studio.col_theme') }}</th>
                        <th>{{ __('cms.studio.col_security') }}</th>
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
                                        <form method="POST" action="{{ route('admin.themes.activate', $slug) }}" @if($templateWarnings[$slug] ?? []) data-confirm="{{ __('cms.studio.activate_confirm', ['count' => count($templateWarnings[$slug])]) }}" @endif>
                                            @csrf
                                            @if($templateWarnings[$slug] ?? [])
                                                <input type="hidden" name="confirm_warnings" value="1">
                                            @endif
                                            <button type="submit" class="btn btn-primary btn-sm">{{ __('cms.studio.activate_theme') }}</button>
                                        </form>
                                    @endif
                                    <a href="{{ route('admin.themes.editor', $slug) }}" class="btn btn-secondary btn-sm">
                                        {{ \App\Support\ThemeManager::isBuiltIn($slug) ? __('cms.studio.view_files') : __('cms.studio.open_editor') }}
                                    </a>
                                    @unless(\App\Support\ThemeManager::isBuiltIn($slug))
                                        @include('admin.extensions._restore_button', ['kind' => 'theme'])
                                    @endunless
                                    @if(! \App\Support\ThemeManager::isBuiltIn($slug) && ! $theme['is_active'])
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
