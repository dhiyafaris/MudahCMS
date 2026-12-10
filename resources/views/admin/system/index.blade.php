@extends('admin.layouts.app')

@section('title', __('cms.system.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.system.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.system.subtitle') }}</p>
        </div>
    </div>

    <div class="form-grid">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.system.backup_title') }}</h2>
            </div>
            <div class="card-body">
                <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.system.backup_desc') }}</p>
                @if($canBackupSqlite)
                    <a href="{{ route('admin.system.backup') }}" class="btn btn-primary">
                        &#11015; {{ __('cms.system.backup_btn') }} ({{ $info['database_size'] }})
                    </a>
                @else
                    <p style="color:var(--danger);font-weight:700;">SQLite database file not available.</p>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.system.cache_title') }}</h2>
            </div>
            <div class="card-body">
                <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.system.cache_desc') }}</p>
                <form method="POST" action="{{ route('admin.system.clear-cache') }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary">
                        &#8635; {{ __('cms.system.cache_btn') }}
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.system.migrations_title') }}</h2>
            @if(count($pendingMigrations ?? []) > 0)
                <span class="badge badge-warning">{{ count($pendingMigrations) }} {{ __('cms.system.migrations_pending_badge') }}</span>
            @else
                <span class="badge badge-success">{{ __('cms.system.migrations_synced_badge') }}</span>
            @endif
        </div>
        <div class="card-body">
            <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.system.migrations_desc') }}</p>
            <form method="POST" action="{{ route('admin.system.migrate') }}">
                @csrf
                <button type="submit" class="btn {{ count($pendingMigrations ?? []) > 0 ? 'btn-primary' : 'btn-secondary' }}">
                    &#9881; {{ __('cms.system.migrations_btn') }}
                </button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.system.info_title') }}</h2>
        </div>
        <div class="table-responsive">
            <table class="admin-table">
                <tbody>
                    <tr>
                        <th style="width:260px;">Mudah CMS</th>
                        <td><strong>v{{ $info['cms_version'] ?? config('cms.version') }}</strong></td>
                    </tr>
                    <tr>
                        <th>{{ __('cms.system.php_version') }}</th>
                        <td>{{ $info['php_version'] }}</td>
                    </tr>
                    <tr>
                        <th>{{ __('cms.system.laravel_version') }}</th>
                        <td>{{ $info['laravel_version'] }}</td>
                    </tr>
                    <tr>
                        <th>{{ __('cms.system.database_driver') }}</th>
                        <td>{{ $info['database_driver'] }}</td>
                    </tr>
                    <tr>
                        <th>{{ __('cms.system.database_size') }}</th>
                        <td>{{ $info['database_size'] }}</td>
                    </tr>
                    <tr>
                        <th>{{ __('cms.system.active_theme') }}</th>
                        <td><code>themes/{{ $info['active_theme'] }}</code></td>
                    </tr>
                    <tr>
                        <th>{{ __('cms.system.uploads_count') }}</th>
                        <td>{{ $info['uploads_count'] }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
@endsection
