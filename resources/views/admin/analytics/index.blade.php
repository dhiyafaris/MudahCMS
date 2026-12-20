@extends('admin.layouts.app')

@section('title', __('cms.analytics.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.analytics.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.analytics.subtitle') }}</p>
        </div>
        @if(auth()->user()->isSuperAdmin())
            <div class="btn-group">
                <form method="POST" action="{{ route('admin.analytics.toggle') }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary">
                        {{ $stats['enabled'] ? __('cms.analytics.pause_btn') : __('cms.analytics.resume_btn') }}
                    </button>
                </form>
                <form method="POST" action="{{ route('admin.analytics.reset') }}" data-confirm="{{ __('cms.analytics.confirm_reset') }}">
                    @csrf
                    <button type="submit" class="btn btn-danger-outline">{{ __('cms.analytics.reset_btn') }}</button>
                </form>
            </div>
        @endif
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">{{ __('cms.analytics.today') }}</div>
            <div class="stat-value">{{ number_format($stats['today']) }}</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">{{ __('cms.analytics.last_7') }}</div>
            <div class="stat-value">{{ number_format($stats['last_7']) }}</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">{{ __('cms.analytics.last_30') }}</div>
            <div class="stat-value">{{ number_format($stats['last_30']) }}</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">{{ __('cms.analytics.total') }}</div>
            <div class="stat-value">{{ number_format($stats['total']) }}</div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.analytics.chart_title') }}</h2>
            <span class="badge {{ $stats['enabled'] ? 'badge-success' : 'badge-warning' }}">
                {{ $stats['enabled'] ? __('cms.analytics.tracking_active') : __('cms.analytics.tracking_paused') }}
            </span>
        </div>
        <div class="card-body">
            <div style="display:grid;grid-template-columns:repeat(14, minmax(0, 1fr));gap:8px;align-items:end;height:180px;padding-top:16px;">
                @foreach($stats['daily'] as $day)
                    @php
                        $pct = $stats['max_daily'] > 0 ? round(($day['views'] / $stats['max_daily']) * 100) : 0;
                        $height = max(6, $pct);
                    @endphp
                    <div style="display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;gap:6px;" title="{{ __('cms.analytics.day_views', ['day' => $day['label'], 'count' => $day['views']]) }}">
                        <span style="font-size:12px;font-weight:700;color:var(--text-muted);">{{ $day['views'] }}</span>
                        <div style="width:100%;max-width:34px;height:{{ $height }}%;background:{{ $day['views'] > 0 ? '#1d4ed8' : '#e2e8f0' }};border-radius:6px 6px 2px 2px;"></div>
                        <span style="font-size:11px;color:var(--text-muted);white-space:nowrap;">{{ substr($day['label'], 0, 2) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.analytics.top_pages') }}</h2>
        </div>
        <div class="table-responsive">
            @if($stats['top_pages']->isEmpty())
                <div class="card-body">
                    <p style="margin:0;color:var(--text-muted);">{{ __('cms.analytics.empty') }}</p>
                </div>
            @else
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>{{ __('cms.analytics.col_path') }}</th>
                            <th>{{ __('cms.analytics.col_title') }}</th>
                            <th>{{ __('cms.analytics.col_views') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($stats['top_pages'] as $row)
                            <tr>
                                <td><code>{{ $row->path }}</code></td>
                                <td>{{ $row->page_title ?: '—' }}</td>
                                <td><strong>{{ number_format($row->total_views) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection
