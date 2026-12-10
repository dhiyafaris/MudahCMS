@extends('admin.layouts.app')

@section('title', __('cms.dashboard.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.dashboard.welcome', ['name' => auth()->user()->name]) }}</h1>
            <p class="page-subtitle">{{ __('cms.dashboard.subtitle') }}</p>
        </div>
        <div class="btn-group">
            <a href="{{ route('admin.posts.create') }}" class="btn btn-primary">
                + {{ __('cms.dashboard.new_post_cta') }}
            </a>
            <a href="{{ route('admin.pages.create') }}" class="btn btn-secondary">
                + {{ __('cms.dashboard.new_page_cta') }}
            </a>
        </div>
    </div>

    <div class="hero-cta-card">
        <div>
            <h2>{{ __('cms.dashboard.edit_live_cta') }}</h2>
            <p>{{ __('cms.dashboard.edit_live_desc') }}</p>
        </div>
        <a href="{{ route('home', ['edit' => 1]) }}" class="btn btn-white">
            &#9998; {{ __('cms.nav.edit_website_live') }}
        </a>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">{{ __('cms.dashboard.stats_posts_published') }}</div>
            <div class="stat-value">{{ $stats['posts_published'] }}</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">{{ __('cms.dashboard.stats_posts_draft') }}</div>
            <div class="stat-value">{{ $stats['posts_draft'] }}</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">{{ __('cms.dashboard.stats_pages') }}</div>
            <div class="stat-value">{{ $stats['pages_total'] }}</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">{{ __('cms.dashboard.stats_media') }}</div>
            <div class="stat-value">{{ $stats['media_total'] }}</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">{{ __('cms.forms.title') }} ({{ __('cms.forms.unread') }})</div>
            <div class="stat-value"><a href="{{ route('admin.submissions.index') }}" style="color:inherit;">{{ $stats['unread_messages'] ?? 0 }}</a></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">{{ __('cms.analytics.last_30') }}</div>
            <div class="stat-value"><a href="{{ route('admin.analytics.index') }}" style="color:inherit;">{{ $stats['views_30d'] ?? 0 }}</a></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.dashboard.recent_posts') }}</h2>
            <a href="{{ route('admin.posts.index') }}" class="btn btn-secondary btn-sm">{{ __('cms.dashboard.view_all_posts') }}</a>
        </div>
        <div class="table-responsive">
            @if($recentPosts->isEmpty())
                <div class="card-body">
                    <p style="margin:0;color:var(--text-muted);">{{ __('cms.common.no_results') }}</p>
                </div>
            @else
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>{{ __('cms.posts.field_title') }}</th>
                            <th>{{ __('cms.common.status') }}</th>
                            <th>{{ __('cms.common.updated_at') }}</th>
                            <th>{{ __('cms.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentPosts as $post)
                            <tr>
                                <td>
                                    <strong>{{ $post->title }}</strong>
                                </td>
                                <td>
                                    <span class="badge {{ $post->isPublished() ? 'badge-success' : 'badge-warning' }}">
                                        {{ __('cms.status.'.$post->status) }}
                                    </span>
                                </td>
                                <td>{{ $post->updated_at->format('d M Y, H:i') }}</td>
                                <td>
                                    <div class="btn-group">
                                        <a href="{{ route('admin.posts.edit', $post) }}" class="btn btn-secondary btn-sm">
                                            {{ __('cms.common.edit') }}
                                        </a>
                                        <a href="{{ $post->publicUrl() }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                                            {{ __('cms.common.view') }}
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.dashboard.quick_guide_title') }}</h2>
        </div>
        <div class="card-body">
            <ol style="margin:0;padding-left:22px;display:grid;gap:10px;">
                <li>{{ __('cms.dashboard.quick_guide_1') }}</li>
                <li>{{ __('cms.dashboard.quick_guide_2') }}</li>
                <li>{{ __('cms.dashboard.quick_guide_3') }}</li>
            </ol>
        </div>
    </div>
@endsection
