@extends('admin.layouts.app')

@section('title', __('cms.system.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.system.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.system.subtitle') }}</p>
        </div>
    </div>

    @include('admin.partials.jump-nav')

    @include('admin.system._updates')

    @if($hasSavedBlocks)
        <div class="alert alert-warning">
            {{ __('cms.blocks.still_saved') }}
            <a href="{{ route('admin.blocks.index') }}">{{ __('cms.blocks.title') }}</a>
        </div>
    @endif

    <div class="form-grid">
        <div class="card" id="backup" data-jump="{{ __('cms.jump.backup') }}">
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
                    <p style="color:var(--danger);font-weight:700;">{{ __('cms.system.sqlite_missing') }}</p>
                @endif
            </div>
        </div>

        <div class="card" id="cache" data-jump="{{ __('cms.jump.cache') }}">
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

                @if($imageCopies !== null)
                    <div id="image-copies" style="margin-top:20px;padding-top:16px;border-top:1px solid var(--border);">
                        <strong>{{ __('cms.system.images_title') }}</strong>
                        <p style="margin:4px 0 10px;color:var(--text-muted);">{{ __('cms.system.images_desc', ['count' => $imageCopies['missing']]) }}</p>
                        @if($imageCopies['missing'] > 0)
                            <form method="POST" action="{{ route('admin.system.images') }}">
                                @csrf
                                <button type="submit" class="btn btn-secondary">{{ __('cms.system.images_btn') }}</button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if($canBackupSqlite)
        <div class="card" id="saved-backups" data-jump="{{ __('cms.jump.saved') }}">
            <div class="card-header">
                <h2 class="card-title">{!! cms_icon('database', 16) !!} {{ __('cms.system.saved_title') }}</h2>
                <form method="POST" action="{{ route('admin.system.backups.save') }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary btn-sm">{{ __('cms.system.save_now_btn') }}</button>
                </form>
            </div>
            <div class="card-body">
                <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.system.saved_desc', ['auto' => \App\Support\Backup\BackupManager::KEEP_AUTO, 'manual' => \App\Support\Backup\BackupManager::KEEP_MANUAL]) }}</p>

                @if($autoBackup && $autoBackupFailedAt !== '')
                    <div class="alert alert-warning" role="status">{{ __('cms.system.auto_failed', ['time' => \App\Support\Cms::localTime(\Illuminate\Support\Carbon::parse($autoBackupFailedAt))->format('d M Y, H:i')]) }}</div>
                @endif

                <form method="POST" action="{{ route('admin.system.backups.auto') }}" style="display:flex;align-items:center;gap:10px;margin-bottom:16px;">
                    @csrf
                    <input type="hidden" name="backup_auto" value="0">
                    <label class="form-check" style="margin:0;">
                        <input type="checkbox" name="backup_auto" value="1" @checked($autoBackup)>
                        <span>{{ __('cms.system.auto_label') }}</span>
                    </label>
                    <button type="submit" class="btn btn-secondary btn-sm">{{ __('cms.common.save') }}</button>
                </form>

                @if(count($savedBackups) > 0)
                    <div class="table-responsive" style="margin-bottom:16px;">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>{{ __('cms.system.saved_when') }}</th>
                                    <th>{{ __('cms.system.saved_kind') }}</th>
                                    <th>{{ __('cms.system.database_size') }}</th>
                                    <th>{{ __('cms.common.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($savedBackups as $backup)
                                    <tr>
                                        <td style="overflow-wrap:anywhere;">{{ $backup['kind'] === 'locked' ? $backup['name'] : \App\Support\Cms::localTimestamp($backup['time'])->format('Y-m-d H:i') }}</td>
                                        <td><span class="badge badge-neutral">{{ __('cms.system.kind_'.$backup['kind']) }}</span></td>
                                        <td>{{ number_format($backup['size'] / 1048576, 2) }} MB</td>
                                        <td>
                                            <form method="POST" action="{{ route('admin.system.backups.delete', $backup['name']) }}" data-confirm="{{ __('cms.common.confirm_delete') }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.common.delete') }}</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p style="color:var(--text-muted);">{{ __('cms.system.saved_empty') }}</p>
                @endif

                <h3 id="restore" data-jump="{{ __('cms.jump.restore') }}" style="margin:20px 0 6px;font-size:1rem;">{{ __('cms.system.restore_title') }}</h3>
                <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.system.restore_desc') }} {{ __('cms.system.restore_max', ['size' => $maxUpload]) }}</p>
                <form method="POST" action="{{ route('admin.system.backups.restore') }}" enctype="multipart/form-data" data-confirm="{{ __('cms.system.restore_confirm') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                    @csrf
                    <div style="flex:1;min-width:200px;">
                        <label class="form-label" for="saved_backup">{{ __('cms.system.restore_from_saved') }}</label>
                        <select id="saved_backup" name="saved_backup" class="form-select">
                            <option value="">-</option>
                            @foreach($savedBackups as $backup)
                                <option value="{{ $backup['name'] }}">{{ $backup['kind'] === 'locked' ? $backup['name'] : \App\Support\Cms::localTimestamp($backup['time'])->format('Y-m-d H:i') }} ({{ __('cms.system.kind_'.$backup['kind']) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="flex:1;min-width:200px;">
                        <label class="form-label" for="backup_file">{{ __('cms.system.restore_from_file') }}</label>
                        <input id="backup_file" type="file" name="backup_file" accept=".sqlite,.locked,application/x-sqlite3,application/octet-stream" class="form-control">
                    </div>
                    <div style="flex:1;min-width:200px;">
                        <label class="form-label" for="recovery_code">{{ __('cms.offsite.code_field') }}</label>
                        <input id="recovery_code" type="text" name="recovery_code" class="form-control" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="100">
                    </div>
                    <div style="flex:1;min-width:200px;">
                        <label class="form-label" for="restore_pw">{{ __('cms.security.confirm_password_label') }}</label>
                        <input id="restore_pw" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
                    </div>
                    <button type="submit" class="btn btn-danger-outline">{{ __('cms.system.restore_btn') }}</button>
                </form>
            </div>
        </div>
    @endif

    @if($canBackupSqlite)
        @include('admin.system._offsite')
    @endif

    <div class="card" id="database-updates" data-jump="{{ __('cms.jump.database') }}">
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

    <div class="card" id="environment" data-jump="{{ __('cms.jump.server') }}">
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

    <div class="card" id="security-audit-log" data-jump="{{ __('cms.jump.log') }}">
        <div class="card-header">
            <h2 class="card-title">{!! cms_icon('shield', 17) !!} {{ __('cms.security.audit_log_title') }}</h2>
            @if(($securityLogs ?? collect())->isNotEmpty())
                <form method="POST" action="{{ route('admin.system.security-logs.clear') }}" data-confirm="{{ __('cms.security.confirm_clear_logs') }}">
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
                            <td style="white-space:nowrap;font-size:0.84rem;color:var(--text-muted);">{{ \App\Support\Cms::localTime($log->created_at)?->format('Y-m-d H:i:s') }}</td>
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
