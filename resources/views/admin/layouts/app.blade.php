<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', __('cms.nav.dashboard')) — {{ cms_setting('site_title', __('cms.app_name')) }}</title>
    <link rel="stylesheet" href="{{ asset('cms-assets/admin.css') }}">
</head>
<body>
<div class="admin-shell">
    <div id="admin-sidebar-backdrop" class="sidebar-backdrop"></div>

    <aside id="admin-sidebar" class="admin-sidebar" aria-label="Admin Navigation">
        @php
            $activeSiteMode = \App\Support\SiteMode::current();
            $activeModeDef = \App\Support\SiteMode::find($activeSiteMode);
        @endphp
        <div class="sidebar-brand">
            <a href="{{ route('admin.dashboard') }}" class="sidebar-brand-title">
                {{ cms_setting('site_title', __('cms.app_name')) }}
            </a>
            <span class="sidebar-brand-sub">{{ __('cms.app_name') }} &middot; {{ $activeModeDef['icon'] }} {{ __($activeModeDef['label_key']) }}</span>
        </div>

        <nav class="sidebar-nav">
            <a href="{{ route('admin.builder.home') }}" class="sidebar-link sidebar-link-cta">
                &#9998; {{ __('cms.builder.open_builder_btn') }}
            </a>

            <a href="{{ route('admin.dashboard') }}" class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}">
                {{ __('cms.nav.dashboard') }}
            </a>

            <div class="sidebar-section">{{ __('cms.nav.content_section') }}</div>
            @if($activeSiteMode === \App\Support\SiteMode::MODE_LINK_IN_BIO)
                <a href="{{ route('admin.bio-links.index') }}" class="sidebar-link {{ request()->routeIs('admin.bio-links.*') ? 'is-active' : '' }}">
                    🔗 {{ __('cms.nav.bio_links') }}
                </a>
            @endif
            @if($activeSiteMode === \App\Support\SiteMode::MODE_GALLERY)
                <a href="{{ route('admin.gallery.index') }}" class="sidebar-link {{ request()->routeIs('admin.gallery.*') ? 'is-active' : '' }}">
                    🖼️ {{ __('cms.nav.gallery') }}
                </a>
            @endif
            @if($activeSiteMode === \App\Support\SiteMode::MODE_ECOMMERCE)
                <a href="{{ route('admin.products.index') }}" class="sidebar-link {{ request()->routeIs('admin.products.*') ? 'is-active' : '' }}">
                    🛍️ {{ __('cms.nav.products') }}
                </a>
                <a href="{{ route('admin.orders.index') }}" class="sidebar-link {{ request()->routeIs('admin.orders.*') ? 'is-active' : '' }}">
                    🧾 {{ __('cms.nav.orders') }}
                </a>
            @endif
            <a href="{{ route('admin.posts.index') }}" class="sidebar-link {{ request()->routeIs('admin.posts.*') ? 'is-active' : '' }}">
                {{ __('cms.nav.posts') }}
            </a>
            <a href="{{ route('admin.pages.index') }}" class="sidebar-link {{ request()->routeIs('admin.pages.*') ? 'is-active' : '' }}">
                {{ __('cms.nav.pages') }}
            </a>
            <a href="{{ route('admin.media.index') }}" class="sidebar-link {{ request()->routeIs('admin.media.*') ? 'is-active' : '' }}">
                {{ __('cms.nav.media') }}
            </a>
            <a href="{{ route('admin.submissions.index') }}" class="sidebar-link {{ request()->routeIs('admin.submissions.*') ? 'is-active' : '' }}">
                {{ __('cms.nav.submissions') }}
            </a>
            <a href="{{ route('admin.analytics.index') }}" class="sidebar-link {{ request()->routeIs('admin.analytics.*') ? 'is-active' : '' }}">
                {{ __('cms.nav.analytics') }}
            </a>

            <div class="sidebar-section">{{ __('cms.nav.modules_section') }}</div>
            @if($activeSiteMode !== \App\Support\SiteMode::MODE_ECOMMERCE)
                <a href="{{ route('admin.products.index') }}" class="sidebar-link {{ request()->routeIs('admin.products.*') ? 'is-active' : '' }}">
                    🛍️ {{ __('cms.nav.products') }}
                </a>
                <a href="{{ route('admin.orders.index') }}" class="sidebar-link {{ request()->routeIs('admin.orders.*') ? 'is-active' : '' }}">
                    🧾 {{ __('cms.nav.orders') }}
                </a>
            @endif
            @if($activeSiteMode !== \App\Support\SiteMode::MODE_GALLERY)
                <a href="{{ route('admin.gallery.index') }}" class="sidebar-link {{ request()->routeIs('admin.gallery.*') ? 'is-active' : '' }}">
                    🖼️ {{ __('cms.nav.gallery') }}
                </a>
            @endif
            @if($activeSiteMode !== \App\Support\SiteMode::MODE_LINK_IN_BIO)
                <a href="{{ route('admin.bio-links.index') }}" class="sidebar-link {{ request()->routeIs('admin.bio-links.*') ? 'is-active' : '' }}">
                    🔗 {{ __('cms.nav.bio_links') }}
                </a>
            @endif

            <div class="sidebar-section">{{ __('cms.nav.site_section') }}</div>
            <a href="{{ route('admin.design.customize') }}" class="sidebar-link {{ request()->routeIs('admin.design.*') ? 'is-active' : '' }}">
                {{ __('cms.nav.design') }}
            </a>
            <a href="{{ route('admin.addons.index') }}" class="sidebar-link {{ request()->routeIs('admin.addons.*') ? 'is-active' : '' }}">
                {{ __('cms.nav.addons') }}
            </a>
            <a href="{{ route('admin.revisions.index') }}" class="sidebar-link {{ request()->routeIs('admin.revisions.*') ? 'is-active' : '' }}">
                {{ __('cms.nav.revisions') }}
            </a>
            <a href="{{ route('admin.settings.edit') }}" class="sidebar-link {{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}">
                {{ __('cms.nav.settings') }}
            </a>
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="sidebar-link">
                {{ __('cms.nav.view_website') }} &#8599;
            </a>

            @if(auth()->user()->isSuperAdmin())
                <div class="sidebar-section">{{ __('cms.nav.developer_section') }}</div>
                <a href="{{ route('admin.ai-themes.index') }}" class="sidebar-link {{ request()->routeIs('admin.ai-themes.*') ? 'is-active' : '' }}">
                    ✨ {{ __('cms.nav.ai_themes') }}
                </a>
                <a href="{{ route('admin.themes.index') }}" class="sidebar-link {{ request()->routeIs('admin.themes.*') ? 'is-active' : '' }}">
                    {{ __('cms.nav.themes') }}
                </a>
                <a href="{{ route('admin.blocks.index') }}" class="sidebar-link {{ request()->routeIs('admin.blocks.*') ? 'is-active' : '' }}">
                    {{ __('cms.nav.blocks') }}
                </a>
                <a href="{{ route('admin.users.index') }}" class="sidebar-link {{ request()->routeIs('admin.users.*') ? 'is-active' : '' }}">
                    {{ __('cms.nav.users') }}
                </a>
                <a href="{{ route('admin.system.index') }}" class="sidebar-link {{ request()->routeIs('admin.system.*') ? 'is-active' : '' }}">
                    {{ __('cms.nav.system') }}
                </a>
            @endif
        </nav>

        <div class="sidebar-footer">
            <div class="sidebar-user-name">{{ auth()->user()->name }}</div>
            <div class="sidebar-user-role">{{ auth()->user()->roleLabel() }}</div>
            <div class="sidebar-footer-actions">
                <a href="{{ route('admin.profile.edit') }}" class="btn btn-secondary btn-sm" style="flex:1;">
                    {{ __('cms.nav.profile') }}
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-danger btn-sm">{{ __('cms.auth.sign_out') }}</button>
                </form>
            </div>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <div class="topbar-left">
                <button type="button" id="admin-mobile-menu-btn" class="mobile-menu-btn">
                    &#9776; {{ __('cms.front.menu') }}
                </button>
                <strong class="topbar-title">@yield('title', __('cms.nav.dashboard'))</strong>
            </div>
            <div class="topbar-actions">
                <a href="{{ route('admin.builder.home') }}" class="btn btn-success btn-sm">
                    &#9998; {{ __('cms.builder.open_builder_btn') }}
                </a>
                <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                    {{ __('cms.nav.view_website') }}
                </a>
            </div>
        </header>

        <main class="admin-content">
            @if(session('success'))
                <div class="alert alert-success" role="status">
                    {{ session('success') }}
                </div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    <ul>
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')

            @if(auth()->user()->isSuperAdmin())
                <footer class="admin-brand-footer" data-cms-admin-footer>
                    <span>&copy; {{ date('Y') }} <a href="{{ config('cms.github_url', 'https://github.com/dhiyafaris/MudahCMS') }}" target="_blank" rel="noopener noreferrer">{{ __('cms.app_name') }}</a></span>
                    <span>&middot;</span>
                    <span>v{{ config('cms.version', '1.0.3') }}</span>
                </footer>
            @endif
        </main>
    </div>
</div>

{{-- Reusable Media Library Picker Modal --}}
<div id="admin-media-modal"
     class="admin-modal-backdrop"
     hidden
     data-list-url="{{ route('admin.media.json') }}"
     data-upload-url="{{ route('admin.media.upload-json') }}"
     data-csrf="{{ csrf_token() }}"
     data-use-label="{{ __('cms.media.use_this_image') }}"
     data-empty-label="{{ __('cms.media.empty') }}">
    <div class="admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-media-modal-title">
        <div class="admin-modal-header">
            <h3 id="admin-media-modal-title">{{ __('cms.media.modal_title') }}</h3>
            <button type="button" id="admin-media-modal-close" class="btn btn-secondary btn-sm">&times;</button>
        </div>
        <div class="admin-modal-tabs">
            <button type="button" class="admin-tab-btn is-active" data-tab="library">{{ __('cms.media.tab_library') }}</button>
            <button type="button" class="admin-tab-btn" data-tab="upload">{{ __('cms.media.tab_upload') }}</button>
        </div>
        <div class="admin-modal-body">
            <div id="admin-picker-tab-library">
                <div id="admin-picker-grid" class="picker-grid"></div>
            </div>
            <div id="admin-picker-tab-upload" hidden>
                <div class="form-group">
                    <label class="form-label" for="admin-picker-file">{{ __('cms.media.select_files') }}</label>
                    <input type="file" id="admin-picker-file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif">
                    <span class="form-help">{{ __('cms.media.upload_help') }}</span>
                </div>
                <button type="button" id="admin-picker-upload-btn" class="btn btn-primary">
                    {{ __('cms.media.upload_btn') }}
                </button>
                <p id="admin-picker-upload-status" style="margin-top:12px;font-weight:700;color:#1d4ed8;"></p>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('cms-assets/admin.js') }}" defer></script>
</body>
</html>
