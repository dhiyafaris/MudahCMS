@php
    $panelBrand = auth()->user()?->isSuperAdmin() ? __('cms.app_name') : \App\Support\Cms::clientBrandName();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', __('cms.nav.dashboard')) — {{ cms_setting('site_title', $panelBrand) }}</title>
    <link rel="icon" href="{{ \App\Support\Cms::faviconHref(\App\Support\Cms::clientBrandName()) }}">
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/admin.css') }}">
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/photo-tools.css') }}">
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/photos.css') }}">
</head>
<body>
<div class="admin-shell">
    <div id="admin-sidebar-backdrop" class="sidebar-backdrop"></div>

    <aside id="admin-sidebar" class="admin-sidebar" aria-label="{{ __('cms.nav.admin_navigation') }}">
        @php
            $enabledModules = \App\Support\Cms::enabledModules();
        @endphp
        <div class="sidebar-brand">
            <a href="{{ route('admin.dashboard') }}" class="sidebar-brand-title">
                {{ cms_setting('site_title', $panelBrand) }}
            </a>
            <span class="sidebar-brand-sub">{{ $panelBrand }}</span>
        </div>

        <nav class="sidebar-nav">
            <a href="{{ route('admin.builder.home') }}" class="sidebar-link sidebar-link-cta">
                {!! cms_icon('edit', 15) !!} {{ __('cms.builder.open_builder_btn') }}
            </a>

            <a href="{{ route('admin.dashboard') }}" class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}">
                {!! cms_icon('dashboard', 15) !!} {{ __('cms.nav.dashboard') }}
            </a>

            <div class="sidebar-section">{{ __('cms.nav.content_section') }}</div>
            <a href="{{ route('admin.pages.index') }}" class="sidebar-link {{ request()->routeIs('admin.pages.*') ? 'is-active' : '' }}">
                {!! cms_icon('file', 15) !!} {{ __('cms.nav.pages') }}
            </a>
            @if($enabledModules['blog'])
                <a href="{{ route('admin.posts.index') }}" class="sidebar-link {{ request()->routeIs('admin.posts.*') ? 'is-active' : '' }}">
                    {!! cms_icon('news', 15) !!} {{ \App\Support\Cms::blogLabel() }}
                </a>
            @endif
            <a href="{{ route('admin.media.index') }}" class="sidebar-link {{ request()->routeIs('admin.media.*') ? 'is-active' : '' }}">
                {!! cms_icon('folder', 15) !!} {{ __('cms.nav.media') }}
            </a>
            @if($enabledModules['shop'])
                <a href="{{ route('admin.products.index') }}" class="sidebar-link {{ request()->routeIs('admin.products.*') ? 'is-active' : '' }}">
                    {!! cms_icon('bag', 15) !!} {{ __('cms.nav.products') }}
                </a>
                <a href="{{ route('admin.orders.index') }}" class="sidebar-link {{ request()->routeIs('admin.orders.*') ? 'is-active' : '' }}">
                    {!! cms_icon('receipt', 15) !!} {{ __('cms.nav.orders') }}
                </a>
            @endif
            @if($enabledModules['gallery'])
                <a href="{{ route('admin.gallery.index') }}" class="sidebar-link {{ request()->routeIs('admin.gallery.*') ? 'is-active' : '' }}">
                    {!! cms_icon('image', 15) !!} {{ __('cms.nav.gallery') }}
                </a>
            @endif
            @if($enabledModules['bio_links'])
                <a href="{{ route('admin.bio-links.index') }}" class="sidebar-link {{ request()->routeIs('admin.bio-links.*') ? 'is-active' : '' }}">
                    {!! cms_icon('link', 15) !!} {{ __('cms.nav.bio_links') }}
                </a>
            @endif
            <a href="{{ route('admin.submissions.index') }}" class="sidebar-link {{ request()->routeIs('admin.submissions.*') ? 'is-active' : '' }}">
                {!! cms_icon('inbox', 15) !!} {{ __('cms.nav.submissions') }}
            </a>
            <a href="{{ route('admin.analytics.index') }}" class="sidebar-link {{ request()->routeIs('admin.analytics.*') ? 'is-active' : '' }}">
                {!! cms_icon('chart', 15) !!} {{ __('cms.nav.analytics') }}
            </a>

            <div class="sidebar-section">{{ __('cms.nav.site_section') }}</div>
            <a href="{{ route('admin.design.customize') }}" class="sidebar-link {{ request()->routeIs('admin.design.*') ? 'is-active' : '' }}">
                {!! cms_icon('palette', 15) !!} {{ __('cms.nav.design') }}
            </a>
            <a href="{{ route('admin.addons.index') }}" class="sidebar-link {{ request()->routeIs('admin.addons.*') ? 'is-active' : '' }}">
                {!! cms_icon('puzzle', 15) !!} {{ __('cms.nav.addons') }}
            </a>
            <a href="{{ route('admin.revisions.index') }}" class="sidebar-link {{ request()->routeIs('admin.revisions.*') ? 'is-active' : '' }}">
                {!! cms_icon('history', 15) !!} {{ __('cms.nav.revisions') }}
            </a>
            <a href="{{ route('admin.settings.edit') }}" class="sidebar-link {{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}">
                {!! cms_icon('settings', 15) !!} {{ __('cms.nav.settings') }}
            </a>
            <a href="{{ route('admin.guide.index') }}" class="sidebar-link {{ request()->routeIs('admin.guide.*') ? 'is-active' : '' }}">
                {!! cms_icon('book', 15) !!} {{ __('cms.nav.guide') }}
            </a>
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="sidebar-link">
                {!! cms_icon('globe', 15) !!} {{ __('cms.nav.view_website') }} {!! cms_icon('arrow-up-right', 13) !!}
            </a>

            @if(auth()->user()->isSuperAdmin())
                <div class="sidebar-section">{{ __('cms.nav.developer_section') }}</div>
                <a href="{{ route('admin.ai-themes.index') }}" class="sidebar-link {{ request()->routeIs('admin.ai-themes.*') ? 'is-active' : '' }}">
                    {!! cms_icon('sparkles', 15) !!} {{ __('cms.nav.ai_studio') }}
                </a>
                <a href="{{ route('admin.themes.index') }}" class="sidebar-link {{ request()->routeIs('admin.themes.*') ? 'is-active' : '' }}">
                    {!! cms_icon('code', 15) !!} {{ __('cms.nav.themes') }}
                </a>
                <a href="{{ route('admin.users.index') }}" class="sidebar-link {{ request()->routeIs('admin.users.*') ? 'is-active' : '' }}">
                    {!! cms_icon('users', 15) !!} {{ __('cms.nav.users') }}
                </a>
                <a href="{{ route('admin.system.index') }}" class="sidebar-link {{ request()->routeIs('admin.system.*') ? 'is-active' : '' }}">
                    {!! cms_icon('server', 15) !!} {{ __('cms.nav.system') }}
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
                    {!! cms_icon('menu', 16) !!} {{ __('cms.front.menu') }}
                </button>
                <strong class="topbar-title">@yield('title', __('cms.nav.dashboard'))</strong>
            </div>
            <div class="topbar-actions">
                <a href="{{ route('admin.builder.home') }}" class="btn btn-success btn-sm">
                    {!! cms_icon('edit', 14) !!} {{ __('cms.builder.open_builder_btn') }}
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

            @if(session('error'))
                <div class="alert alert-danger" role="alert">
                    {{ session('error') }}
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
                    <span>&copy; {{ \App\Support\Cms::localNow()->format('Y') }} <a href="{{ config('cms.github_url', 'https://github.com/dhiyafaris/MudahCMS') }}" target="_blank" rel="noopener noreferrer">{{ __('cms.app_name') }}</a></span>
                    <span>&middot;</span>
                    <span>v{{ config('cms.version') }}</span>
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
                <input type="search" id="admin-picker-search" class="form-control" style="margin-bottom:12px;"
                    placeholder="{{ __('cms.media.search_placeholder') }}" aria-label="{{ __('cms.media.search_placeholder') }}">
                <div id="admin-picker-grid" class="picker-grid"></div>
                <div style="text-align:center;margin-top:12px;">
                    <button type="button" id="admin-picker-more" class="btn btn-secondary btn-sm" hidden>{{ __('cms.media.load_more') }}</button>
                </div>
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

@php
    // Admin script text, keyed by its English wording (English is the fallback in admin.js).
    $adminUiText = [
        'Loading...' => __('cms.media.js_loading'),
        'Failed to load media library.' => __('cms.media.js_load_failed'),
        'Please select an image file first.' => __('cms.media.js_select_first'),
        'Uploading...' => __('cms.media.js_uploading'),
        'Upload failed.' => __('cms.media.js_upload_failed'),
        'Copy URL:' => __('cms.media.js_copy_url_prompt'),
        'Text formatting' => __('cms.common.wysiwyg_toolbar'),
        'Text style' => __('cms.common.wysiwyg_text_style'),
        'Paragraph' => __('cms.common.wysiwyg_paragraph'),
        'Heading 2' => __('cms.common.wysiwyg_h2'),
        'Heading 3' => __('cms.common.wysiwyg_h3'),
        'Heading 4' => __('cms.common.wysiwyg_h4'),
        'Quote' => __('cms.common.wysiwyg_quote'),
        'Code Block' => __('cms.common.wysiwyg_code_block'),
        'Bold (Ctrl+B)' => __('cms.common.wysiwyg_bold'),
        'Italic (Ctrl+I)' => __('cms.common.wysiwyg_italic'),
        'Underline (Ctrl+U)' => __('cms.common.wysiwyg_underline'),
        'Strikethrough' => __('cms.common.wysiwyg_strike'),
        'Inline Code' => __('cms.common.wysiwyg_inline_code'),
        'Clear Formatting' => __('cms.common.wysiwyg_clear'),
        'Text Color' => __('cms.common.wysiwyg_text_color'),
        'Highlight Color' => __('cms.common.wysiwyg_highlight'),
        'Align Left' => __('cms.common.wysiwyg_align_left'),
        'Align Center' => __('cms.common.wysiwyg_align_center'),
        'Align Right' => __('cms.common.wysiwyg_align_right'),
        'Justify' => __('cms.common.wysiwyg_justify'),
        'Bullet List' => __('cms.common.wysiwyg_bullets'),
        'Numbered List' => __('cms.common.wysiwyg_numbers'),
        'Horizontal Line' => __('cms.common.wysiwyg_hr'),
        'Table' => __('cms.common.wysiwyg_table'),
        'Insert Table' => __('cms.common.wysiwyg_insert_table'),
        'Table size (rows x columns, e.g. 3x3):' => __('cms.common.wysiwyg_table_prompt'),
        'Header' => __('cms.common.wysiwyg_table_header'),
        'Cell' => __('cms.common.wysiwyg_table_cell'),
        'https://example.com or /about' => __('cms.common.wysiwyg_link_placeholder'),
        'New tab' => __('cms.common.wysiwyg_new_tab'),
        'Apply' => __('cms.common.wysiwyg_apply'),
        'Unlink' => __('cms.common.wysiwyg_unlink'),
        'Link' => __('cms.common.wysiwyg_link'),
        'Insert / Edit Link' => __('cms.common.wysiwyg_link_title'),
        'Image' => __('cms.common.wysiwyg_image'),
        'Insert Image from Media Library' => __('cms.common.wysiwyg_image_title'),
        ...__('cms.photo_tools'),
        'Shortcode' => __('cms.common.wysiwyg_shortcode'),
        'Insert Add-on Shortcode' => __('cms.common.wysiwyg_shortcode_title'),
        'Enter Add-on slug (e.g. contact-form):' => __('cms.common.wysiwyg_shortcode_prompt'),
        'Undo' => __('cms.common.wysiwyg_undo'),
        'Redo' => __('cms.common.wysiwyg_redo'),
        'Toggle HTML Source View' => __('cms.common.wysiwyg_source'),
        'Copied!' => __('cms.common.copied'),
        'You have unsaved changes.' => __('cms.common.unsaved_changes'),
        'Discard' => __('cms.common.discard_changes'),
        'Discard your changes? This cannot be undone.' => __('cms.common.discard_confirm'),
        'You have unsaved changes. Leave this page anyway?' => __('cms.common.leave_unsaved_confirm'),
        'Save Changes' => __('cms.common.save'),
    ];
@endphp
<script id="admin-error-fields" type="application/json">{!! json_encode(array_map(fn ($m) => $m[0] ?? '', $errors->getMessages()) ?: new stdClass, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<script id="admin-i18n-json" type="application/json">{!! json_encode($adminUiText, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<script src="{{ cms_asset('cms-assets/photo-tools.js') }}" defer></script>
<script src="{{ cms_asset('cms-assets/admin.js') }}" defer></script>
</body>
</html>
