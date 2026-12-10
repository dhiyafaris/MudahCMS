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

    <div class="card concept-guide-card">
        <div class="card-header">
            <h2 class="card-title">
                {{ $activeModeDef['icon'] }} {{ __('cms.dashboard.concept_guide_title') }}: {{ __($activeModeDef['label_key']) }}
            </h2>
            <span class="badge badge-neutral">themes/{{ $activeTheme }}</span>
        </div>
        <div class="card-body">
            <p style="margin:0 0 14px;color:var(--text-muted);">
                {{ __('cms.dashboard.concept_tip_'.$activeMode) }}
            </p>
            <div class="btn-group">
                @if($activeMode === \App\Support\SiteMode::MODE_ECOMMERCE)
                    <a href="{{ route('admin.products.index') }}" class="btn btn-primary btn-sm">
                        🛍️ {{ __('cms.nav.products') }} ({{ $stats['products_total'] }})
                    </a>
                    <a href="{{ route('admin.orders.index') }}" class="btn btn-secondary btn-sm">
                        🧾 {{ __('cms.nav.orders') }} ({{ $stats['orders_pending'] }})
                    </a>
                    <a href="{{ route('admin.settings.edit') }}#shop-settings" class="btn btn-secondary btn-sm">
                        💳 {{ __('cms.shop.section_title') }}
                    </a>
                @elseif($activeMode === \App\Support\SiteMode::MODE_GALLERY)
                    <a href="{{ route('admin.gallery.index') }}" class="btn btn-primary btn-sm">
                        🖼️ {{ __('cms.nav.gallery') }} ({{ $stats['gallery_total'] }})
                    </a>
                    <a href="{{ route('admin.media.index') }}" class="btn btn-secondary btn-sm">
                        {{ __('cms.nav.media') }}
                    </a>
                @elseif($activeMode === \App\Support\SiteMode::MODE_LINK_IN_BIO)
                    <a href="{{ route('admin.bio-links.index') }}" class="btn btn-primary btn-sm">
                        🔗 {{ __('cms.nav.bio_links') }} ({{ $stats['bio_links_total'] }})
                    </a>
                    <a href="{{ route('admin.settings.edit') }}#social-settings" class="btn btn-secondary btn-sm">
                        {{ __('cms.settings.section_social') }}
                    </a>
                @elseif($activeMode === \App\Support\SiteMode::MODE_LANDING)
                    <a href="{{ route('home', ['edit' => 1]) }}" class="btn btn-primary btn-sm">
                        &#9998; {{ __('cms.nav.edit_website_live') }}
                    </a>
                    <a href="{{ route('admin.addons.index') }}" class="btn btn-secondary btn-sm">
                        {{ __('cms.nav.addons') }}
                    </a>
                    <a href="{{ route('admin.submissions.index') }}" class="btn btn-secondary btn-sm">
                        {{ __('cms.nav.submissions') }}
                    </a>
                @elseif($activeMode === \App\Support\SiteMode::MODE_BLOG)
                    <a href="{{ route('admin.posts.create') }}" class="btn btn-primary btn-sm">
                        + {{ __('cms.dashboard.new_post_cta') }}
                    </a>
                    <a href="{{ route('admin.posts.index') }}" class="btn btn-secondary btn-sm">
                        {{ __('cms.nav.posts') }}
                    </a>
                @else
                    <a href="{{ route('home', ['edit' => 1]) }}" class="btn btn-primary btn-sm">
                        &#9998; {{ __('cms.nav.edit_website_live') }}
                    </a>
                    <a href="{{ route('admin.posts.index') }}" class="btn btn-secondary btn-sm">
                        {{ __('cms.nav.posts') }}
                    </a>
                @endif
                <a href="{{ route('admin.design.customize') }}" class="btn btn-secondary btn-sm">
                    🎨 {{ __('cms.nav.design') }}
                </a>
                @if(auth()->user()->isSuperAdmin())
                    <a href="{{ route('admin.settings.edit') }}#site-mode-section" class="btn btn-secondary btn-sm">
                        ⚙️ {{ __('cms.dashboard.switch_concept_btn') }}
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
