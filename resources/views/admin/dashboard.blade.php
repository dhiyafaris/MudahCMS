@extends('admin.layouts.app')

@section('title', __('cms.dashboard.title'))

@section('content')
    @include('admin.shop._closed-notice')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.dashboard.welcome', ['name' => auth()->user()->name]) }}</h1>
            <p class="page-subtitle">{{ __('cms.dashboard.subtitle') }}</p>
        </div>
        <div class="btn-group">
            <a href="{{ route('admin.posts.create') }}" class="btn btn-primary">
                + {{ __('cms.dashboard.new_post_cta') }}
            </a>
            @unless(\App\Support\PageBuilder\BuilderPolicy::isStructureLockedFor(auth()->user()))
                <a href="{{ route('admin.pages.create') }}" class="btn btn-secondary">
                    + {{ __('cms.dashboard.new_page_cta') }}
                </a>
            @endunless
        </div>
    </div>

    @if(auth()->user()->isSuperAdmin() && \App\Support\Installer::hasPendingReleaseKey())
        <div class="alert alert-danger" role="alert">
            <strong>{{ __('cms.install.shared_key_title') }}</strong><br>
            {{ __('cms.install.shared_key_body') }}
        </div>
    @endif

    @if($newVersion)
        <div class="alert alert-warning" role="status">
            <strong>{{ __('cms.update.available', ['version' => $newVersion]) }}</strong>
            <a href="{{ route('admin.system.index') }}#updates">{{ __('cms.update.open_link') }}</a>
        </div>
    @endif

    @foreach($offsiteProblems as $problem)
        <div class="alert alert-warning" role="status">
            <strong>{{ __('cms.offsite.dashboard_problem') }}</strong> {{ $problem }}
            <a href="{{ route('admin.system.index') }}#offsite">{{ __('cms.offsite.open_link') }}</a>
        </div>
    @endforeach

    <div class="hero-cta-card">
        <div>
            <h2>{{ __('cms.builder.hero_cta_title') }}</h2>
            <p>{{ __('cms.builder.hero_cta_desc') }}</p>
        </div>
        <a href="{{ route('admin.builder.home') }}" class="btn btn-white">
            {!! cms_icon('edit', 15) !!} {{ __('cms.builder.open_builder_btn') }}
        </a>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.modules.quick_shortcuts_title') }}</h2>
            <span class="badge badge-neutral">themes/{{ $activeTheme }}</span>
        </div>
        <div class="card-body">
            <div class="btn-group">
                <a href="{{ route('admin.builder.home') }}" class="btn btn-primary btn-sm">
                    {!! cms_icon('edit', 14) !!} {{ __('cms.builder.open_builder_btn') }}
                </a>
                <a href="{{ route('admin.design.customize') }}" class="btn btn-secondary btn-sm">
                    {!! cms_icon('palette', 14) !!} {{ __('cms.nav.design') }}
                </a>
                @if($modules['shop'])
                    <a href="{{ route('admin.products.index') }}" class="btn btn-secondary btn-sm">
                        {!! cms_icon('bag', 14) !!} {{ __('cms.nav.products') }} ({{ $stats['products_total'] }})
                    </a>
                    <a href="{{ route('admin.orders.index') }}" class="btn btn-secondary btn-sm">
                        {!! cms_icon('receipt', 14) !!} {{ __('cms.nav.orders') }} ({{ $stats['orders_pending'] }})
                    </a>
                @endif
                @if($modules['gallery'])
                    <a href="{{ route('admin.gallery.index') }}" class="btn btn-secondary btn-sm">
                        {!! cms_icon('image', 14) !!} {{ __('cms.nav.gallery') }} ({{ $stats['gallery_total'] }})
                    </a>
                @endif
                @if($modules['bio_links'])
                    <a href="{{ route('admin.bio-links.index') }}" class="btn btn-secondary btn-sm">
                        {!! cms_icon('link', 14) !!} {{ __('cms.nav.bio_links') }} ({{ $stats['bio_links_total'] }})
                    </a>
                @endif
                @if(auth()->user()->isSuperAdmin())
                    <a href="{{ route('admin.settings.edit') }}#modules-section" class="btn btn-secondary btn-sm">
                        {!! cms_icon('settings', 14) !!} {{ __('cms.modules.manage_btn') }}
                    </a>
                @endif
            </div>
        </div>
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
                                <td>{{ \App\Support\Cms::localTime($post->updated_at)->format('d M Y, H:i') }}</td>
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
            <h2 class="card-title">{!! cms_icon('book', 16) !!} {{ __('cms.dashboard.quick_guide_title') }}</h2>
            <a href="{{ route('admin.guide.index') }}" class="btn btn-primary btn-sm">
                {!! cms_icon('book', 14) !!} {{ __('cms.guide.open_full_guide') }} &rarr;
            </a>
        </div>
        <div class="card-body">
            <ol style="margin:0 0 16px;padding-left:22px;display:grid;gap:10px;">
                <li>{{ __('cms.dashboard.quick_guide_1') }}</li>
                <li>{{ __('cms.dashboard.quick_guide_2') }}</li>
                <li>{{ __('cms.dashboard.quick_guide_3') }}</li>
            </ol>
            <p style="margin:0;color:var(--text-muted);font-size:0.93rem;">
                {{ __('cms.guide.dashboard_hint') }}
                <a href="{{ route('admin.guide.index') }}" style="font-weight:700;">{{ __('cms.guide.open_full_guide') }} &rarr;</a>
            </p>
        </div>
    </div>
@endsection
