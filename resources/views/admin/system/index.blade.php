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
                    <form method="POST" action="{{ route('admin.system.backup') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                        @csrf
                        <div style="flex:1;min-width:200px;max-width:320px;">
                            <label class="form-label" for="backup_pw">{{ __('cms.security.confirm_password_label') }}</label>
                            <input id="backup_pw" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            {!! cms_icon('download', 15) !!} {{ __('cms.system.backup_btn') }} ({{ $info['database_size'] }})
                        </button>
                    </form>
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
                        {!! cms_icon('refresh', 15) !!} {{ __('cms.system.cache_btn') }}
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
                    {!! cms_icon('database', 15) !!} {{ __('cms.system.migrations_btn') }}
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
                    <tr>
                        <th>{{ __('cms.security.admin_path_label') }}</th>
                        <td><code>{{ $info['admin_path'] ?? '/admin' }}</code></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" id="security-audit-log">
        <div class="card-header">
            <h2 class="card-title">{!! cms_icon('shield', 17) !!} {{ __('cms.security.audit_log_title') }}</h2>
            @if(($securityLogs ?? collect())->isNotEmpty())
                <form method="POST" action="{{ route('admin.system.security-logs.clear') }}" onsubmit="return confirm('{{ __('cms.security.confirm_clear_logs') }}');">
                    @csrf
                    <button type="submit" class="btn btn-secondary btn-sm">{{ __('cms.security.clear_logs_btn') }}</button>
                </form>
            @endif
        </div>
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>{{ __('cms.security.col_time') }}</th>
                        <th>{{ __('cms.security.col_event') }}</th>
                        <th>{{ __('cms.security.col_account') }}</th>
                        <th>IP</th>
                        <th>{{ __('cms.security.col_details') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($securityLogs ?? [] as $log)
                        @php
                            $badgeClass = match($log->severity) {
                                'danger' => 'badge-danger',
                                'warning' => 'badge-warning',
                                default => 'badge-neutral',
                            };
                        @endphp
                        <tr>
                            <td style="white-space:nowrap;font-size:0.84rem;color:var(--text-muted);">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                            <td><span class="badge {{ $badgeClass }}">{{ $log->event }}</span></td>
                            <td style="font-size:0.88rem;">{{ $log->user_email ?: '—' }}</td>
                            <td style="font-family:monospace;font-size:0.84rem;">{{ $log->ip_address ?: '—' }}</td>
                            <td style="font-size:0.86rem;color:var(--text-muted);">{{ $log->details ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align:center;color:var(--text-muted);padding:24px;">{{ __('cms.security.audit_log_empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
