<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $page->title }} — {{ __('cms.builder.title') }}</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%230f172a'/%3E%3Ctext x='50%25' y='54%25' dominant-baseline='middle' text-anchor='middle' fill='%23fff' font-family='system-ui,sans-serif' font-size='18' font-weight='700'%3EM%3C/text%3E%3C/svg%3E">
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/builder.css') }}">
</head>
<body>
@php
    $builderConfig = [
        'basePath' => rtrim((string) request()->getBaseUrl(), '/'),
        'page' => [
            'id' => $page->id,
            'title' => $page->title,
            'slug' => $page->slug,
            'status' => $page->status,
            'show_in_nav' => (bool) $page->show_in_nav,
            'nav_order' => (int) $page->nav_order,
            'is_home' => (bool) $page->is_home,
            'hide_header' => (bool) ($page->hide_header ?? false),
            'hide_footer' => (bool) ($page->hide_footer ?? false),
            'meta_title' => (string) ($page->meta_title ?? ''),
            'meta_description' => (string) ($page->meta_description ?? ''),
            'public_url' => $page->publicUrl(),
        ],
        'sections' => $sections,
        'catalog' => $catalog,
        'linkTargets' => $linkTargets ?? [],
        'structureLocked' => $structureLocked,
        'routes' => [
            'preview' => route('admin.builder.preview', $page),
            'save' => route('admin.builder.save', $page),
            'blueprint' => route('admin.builder.blueprint', $page),
            'mediaList' => route('admin.media.json'),
            'mediaUpload' => route('admin.media.upload-json'),
            'builderBase' => route('admin.builder.home'),
            'products' => route('admin.products.index'),
            'gallery' => route('admin.gallery.index'),
            'bioLinks' => route('admin.bio-links.index'),
            'posts' => route('admin.posts.index'),
        ],
        'csrf' => csrf_token(),
        'cspNonce' => cms_csp_nonce(),
        'i18n' => [
            'allSaved' => __('cms.builder.all_saved'),
            'unsaved' => __('cms.builder.unsaved'),
            'saving' => __('cms.builder.saving'),
            'savedToast' => __('cms.builder.saved_toast'),
            'errorToast' => __('cms.builder.error_toast'),
            'lockedMsg' => __('cms.builder.structure_locked_msg'),
            'selectSectionHint' => __('cms.builder.select_section_hint'),
            'confirmDeleteSection' => __('cms.builder.confirm_delete_section'),
            'confirmBlueprint' => __('cms.builder.confirm_blueprint'),
            'pickLink' => __('cms.builder.pick_link'),
        ],
    ];
@endphp

<div id="builder-app" class="builder-app">
    {{-- Top Bar --}}
    <header class="builder-topbar">
        <div class="builder-top-left">
            <a href="{{ route('admin.dashboard') }}" class="builder-back" title="{{ __('cms.nav.dashboard') }}">&lsaquo;</a>
            <div class="builder-page-meta">
                <select id="builder-page-switcher" class="builder-page-select" aria-label="Switch Page">
                    @foreach($allPages as $p)
                        <option value="{{ route('admin.builder.edit', $p) }}" {{ $p->id === $page->id ? 'selected' : '' }}>
                            {{ $p->is_home ? 'Home: '.$p->title : $p->title }}
                        </option>
                    @endforeach
                </select>
                <span id="builder-save-status" class="builder-save-status">{{ __('cms.builder.all_saved') }}</span>
            </div>
            @if(!$structureLocked)
                <button type="button" id="builder-new-page-btn" class="b-btn b-btn-sm" title="{{ __('cms.builder.new_page') }}">+ {{ __('cms.builder.new_page') }}</button>
            @endif
        </div>

        <div class="builder-top-center">
            <div class="builder-vp-group" role="group" aria-label="Viewport Preview">
                <button type="button" class="builder-vp-btn is-active" data-vp="desktop" title="Desktop">{!! cms_icon('monitor', 14) !!} Desktop</button>
                <button type="button" class="builder-vp-btn" data-vp="tablet" title="Tablet">{!! cms_icon('tablet', 14) !!} Tablet</button>
                <button type="button" class="builder-vp-btn" data-vp="mobile" title="Mobile">{!! cms_icon('smartphone', 14) !!} Mobile</button>
            </div>
        </div>

        <div class="builder-top-right">
            <button type="button" id="builder-mobile-preview-btn" class="b-btn b-btn-sm builder-mobile-toggle">{!! cms_icon('eye', 14) !!} Preview</button>
            <button type="button" id="builder-undo-btn" class="b-btn b-btn-icon" title="Undo" disabled>&#8630;</button>
            <button type="button" id="builder-redo-btn" class="b-btn b-btn-icon" title="Redo" disabled>&#8631;</button>
            <a href="{{ $page->publicUrl() }}" id="builder-view-link" target="_blank" rel="noopener" class="b-btn b-btn-sm">{!! cms_icon('eye', 14) !!} {{ __('cms.common.view') }}</a>
            <label class="builder-live-toggle" title="{{ __('cms.builder.live_toggle') }}">
                <input type="checkbox" id="builder-live-checkbox" {{ $page->isPublished() ? 'checked' : '' }}>
                <span id="builder-live-label">{{ $page->isPublished() ? __('cms.builder.status_live') : __('cms.status.draft') }}</span>
            </label>
            <button type="button" id="builder-save-btn" class="b-btn b-btn-primary">{{ __('cms.common.save') }}</button>
        </div>
    </header>

    {{-- Split Workspace --}}
    <div class="builder-workspace">
        {{-- Left 3-Tab Panel --}}
        <aside class="builder-sidebar">
            <div class="builder-tabs {{ $structureLocked ? 'is-locked' : '' }}" role="tablist">
                @if(!$structureLocked)
                    <button type="button" class="builder-tab-btn is-active" data-tab="add">{{ __('cms.builder.tab_add') }}</button>
                @endif
                <button type="button" class="builder-tab-btn {{ $structureLocked ? 'is-active' : '' }}" data-tab="section">{{ __('cms.builder.tab_section') }}</button>
                <button type="button" class="builder-tab-btn" data-tab="page">{{ __('cms.builder.tab_page') }}</button>
            </div>

            <div class="builder-panel-scroll">
                {{-- TAB 1: ADD SECTIONS + ON THIS PAGE --}}
                @if(!$structureLocked)
                    <div id="tab-panel-add">
                        @php
                            $categories = [
                                'layout' => __('cms.builder.cat_layout'),
                                'text' => __('cms.builder.cat_text'),
                                'media' => __('cms.builder.cat_media'),
                                'links' => __('cms.builder.cat_links'),
                                'business' => __('cms.builder.cat_business'),
                            ];
                        @endphp

                        @foreach($categories as $catKey => $catLabel)
                            <div class="b-cat-heading">{{ $catLabel }}</div>
                            <div class="b-catalog-grid">
                                @foreach($catalog as $typeKey => $def)
                                    @if(($def['category'] ?? '') === $catKey)
                                        <button type="button" class="b-catalog-card" data-add-section="{{ $typeKey }}">
                                            <strong>{{ $def['label'] }}</strong>
                                            <span>{{ $def['desc'] }}</span>
                                        </button>
                                    @endif
                                @endforeach
                            </div>
                        @endforeach

                        <div class="b-cat-heading" style="margin-top:22px;">{{ __('cms.builder.on_this_page') }}</div>
                        <div id="builder-outline-list" class="b-outline-list"></div>
                    </div>
                @endif

                {{-- TAB 2: SECTION INSPECTOR --}}
                <div id="tab-panel-section" {{ $structureLocked ? '' : 'hidden' }}>
                    @if($structureLocked)
                        <div class="b-lock-banner">
                            {!! cms_icon('lock', 14) !!} {{ __('cms.builder.structure_locked_msg') }}
                        </div>
                        <div class="b-cat-heading">{{ __('cms.builder.on_this_page_locked') }}</div>
                        <div id="builder-outline-list-locked" class="b-outline-list" style="margin-bottom:14px;"></div>
                    @endif
                    <div id="builder-section-inspector"></div>
                </div>

                {{-- TAB 3: PAGE SETTINGS & BLUEPRINTS --}}
                <div id="tab-panel-page" hidden>
                    <div class="b-field">
                        <label for="bp-title">{{ __('cms.pages.field_title') }}</label>
                        <input id="bp-title" type="text" class="b-input" value="{{ $page->title }}">
                    </div>

                    @if(!$page->is_home && !$structureLocked)
                        <div class="b-field">
                            <label for="bp-slug">{{ __('cms.pages.field_slug') }}</label>
                            <input id="bp-slug" type="text" class="b-input" value="{{ $page->slug }}">
                        </div>
                        <div class="b-row-2">
                            <div class="b-field">
                                <label style="display:flex;align-items:center;gap:6px;cursor:pointer;margin-top:6px;">
                                    <input id="bp-show-nav" type="checkbox" {{ $page->show_in_nav ? 'checked' : '' }}>
                                    <span>{{ __('cms.pages.in_menu') }}</span>
                                </label>
                            </div>
                            <div class="b-field">
                                <label for="bp-nav-order">{{ __('cms.pages.field_nav_order') }}</label>
                                <input id="bp-nav-order" type="number" min="0" max="999" class="b-input" value="{{ $page->nav_order }}">
                            </div>
                        </div>
                    @endif

                    <div class="b-field">
                        <label for="bp-meta-title">{{ __('cms.posts.field_meta_title') }}</label>
                        <input id="bp-meta-title" type="text" class="b-input" value="{{ $page->meta_title }}">
                    </div>
                    <div class="b-field">
                        <label for="bp-meta-desc">{{ __('cms.posts.field_meta_description') }}</label>
                        <textarea id="bp-meta-desc" rows="3" class="b-textarea">{{ $page->meta_description }}</textarea>
                    </div>

                    @if(!$structureLocked)
                        <div class="b-cat-heading" style="margin-top:20px;">{{ __('cms.builder.blueprints_heading') }}</div>
                        <p style="margin:0 0 10px;font-size:12px;color:var(--b-muted);">{{ __('cms.builder.blueprints_help') }}</p>
                        <div class="b-catalog-grid">
                            @foreach($modes as $modeSlug => $modeDef)
                                <button type="button" class="b-catalog-card" data-apply-blueprint="{{ $modeSlug }}">
                                    <strong>{!! cms_icon($modeDef['icon'], 14) !!} {{ __($modeDef['label_key']) }}</strong>
                                    <span>{{ __('cms.builder.load_blueprint') }}</span>
                                </button>
                            @endforeach
                        </div>

                        <div class="b-cat-heading" style="margin-top:20px;">{{ __('cms.builder.page_chrome_heading') }}</div>
                        <p style="margin:0 0 10px;font-size:12px;color:var(--b-muted);">{{ __('cms.builder.page_chrome_help') }}</p>
                        <div style="display:flex;flex-direction:column;gap:8px;padding:10px 12px;border:1px solid var(--b-border);border-radius:10px;background:#fff;">
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;font-weight:600;">
                                <input id="bp-hide-header" type="checkbox" {{ !empty($page->hide_header) ? 'checked' : '' }}>
                                <span>{{ __('cms.builder.hide_header_label') }}</span>
                            </label>
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;font-weight:600;">
                                <input id="bp-hide-footer" type="checkbox" {{ !empty($page->hide_footer) ? 'checked' : '' }}>
                                <span>{{ __('cms.builder.hide_footer_label') }}</span>
                            </label>
                        </div>
                    @endif

                    <div style="margin-top:20px;padding-top:14px;border-top:1px solid var(--b-border);display:flex;flex-direction:column;gap:8px;">
                        <a href="{{ route('admin.design.customize') }}" class="b-btn b-btn-sm" style="width:100%;">{!! cms_icon('palette', 14) !!} {{ __('cms.nav.design') }} (Fonts, Colors &amp; Header)</a>
                        <a href="{{ route('admin.pages.index') }}" class="b-btn b-btn-sm" style="width:100%;">{!! cms_icon('file', 14) !!} {{ __('cms.nav.pages') }}</a>
                    </div>
                </div>
            </div>
        </aside>

        {{-- Right Live Preview Canvas --}}
        <main class="builder-canvas">
            <div id="builder-frame-shell" class="builder-frame-shell vp-desktop">
                <iframe id="builder-preview-iframe" class="builder-iframe" title="Live Page Preview"></iframe>
            </div>
        </main>
    </div>
</div>

{{-- Create New Page Modal --}}
@if(!$structureLocked)
    <div id="builder-new-page-modal" class="b-modal-backdrop" hidden>
        <div class="b-modal" style="max-width:460px;">
            <div class="b-modal-head">
                <h3>{{ __('cms.builder.new_page') }}</h3>
                <button type="button" class="b-btn b-btn-icon" data-close-modal>&times;</button>
            </div>
            <form method="POST" action="{{ route('admin.builder.create-page') }}" class="b-modal-body">
                @csrf
                <div class="b-field">
                    <label for="new-page-title">{{ __('cms.pages.field_title') }}</label>
                    <input id="new-page-title" name="title" type="text" class="b-input" placeholder="e.g. Services, Portfolio, Shop, Contact" required>
                </div>
                <div class="b-field">
                    <label for="new-page-blueprint">{{ __('cms.builder.blueprints_heading') }}</label>
                    <select id="new-page-blueprint" name="blueprint" class="b-select">
                        <option value="blank">{{ __('cms.builder.blueprint_blank') }}</option>
                        @foreach($modes as $modeSlug => $modeDef)
                            <option value="{{ $modeSlug }}">{{ __($modeDef['label_key']) }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="b-btn b-btn-primary" style="width:100%;">{{ __('cms.common.create') }}</button>
            </form>
        </div>
    </div>
@endif

{{-- Media Library Picker Modal --}}
<div id="builder-media-modal" class="b-modal-backdrop" hidden>
    <div class="b-modal">
        <div class="b-modal-head">
            <h3>{{ __('cms.media.modal_title') }}</h3>
            <button type="button" class="b-btn b-btn-icon" data-close-modal>&times;</button>
        </div>
        <div class="b-modal-body">
            <div style="display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap;align-items:center;">
                <input type="file" id="builder-media-file" accept="image/jpeg,image/png,image/webp,image/gif" style="flex:1;min-width:180px;">
                <button type="button" id="builder-media-upload-btn" class="b-btn b-btn-primary b-btn-sm">{{ __('cms.media.upload_btn') }}</button>
            </div>
            <div id="builder-media-grid" class="b-media-grid"></div>
        </div>
    </div>
</div>

<div id="builder-toast" class="b-toast" hidden></div>

<script id="builder-bootstrap-json" type="application/json">{!! json_encode($builderConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<script src="{{ cms_asset('cms-assets/builder.js') }}" defer></script>
</body>
</html>
