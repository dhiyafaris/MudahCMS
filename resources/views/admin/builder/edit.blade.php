<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $page->title }} — {{ __('cms.builder.title') }}</title>
    <link rel="icon" href="{{ \App\Support\Cms::faviconHref(\App\Support\Cms::clientBrandName()) }}">
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/builder.css') }}">
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/photo-tools.css') }}">
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/photos.css') }}">
</head>
<body>
@php
    $builderConfig = [
        'basePath' => \App\Support\Cms::sitePath(),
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
        'maxSections' => \App\Support\PageBuilder\SectionCatalog::MAX_SECTIONS,
        'maxItems' => \App\Support\PageBuilder\SectionCatalog::MAX_ITEMS,
        'routes' => [
            'preview' => route('admin.builder.preview', $page),
            'save' => route('admin.builder.save', $page),
            'token' => route('cms.session.token'),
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
        'editVersion' => $page->editVersion(),
        'starter' => $starter,
        'cspNonce' => cms_csp_nonce(),
        'i18n' => [
            'allSaved' => __('cms.builder.all_saved'),
            'unsaved' => __('cms.builder.unsaved'),
            'saving' => __('cms.builder.saving'),
            'savedToast' => __('cms.builder.saved_toast'),
            'signedOut' => __('cms.builder.signed_out'),
            'tooManySections' => __('cms.builder.too_many_sections', ['max' => \App\Support\PageBuilder\SectionCatalog::MAX_SECTIONS]),
            'tooManyItems' => __('cms.builder.too_many_items', ['max' => \App\Support\PageBuilder\SectionCatalog::MAX_ITEMS]),
            'errorToast' => __('cms.builder.error_toast'),
            'selectSectionHint' => __('cms.builder.select_section_hint'),
            'confirmDeleteSection' => __('cms.builder.confirm_delete_section'),
            'confirmBlueprint' => __('cms.builder.confirm_blueprint'),
            'pickLink' => __('cms.builder.pick_link'),
            'statusLive' => __('cms.builder.status_live'),
            'statusDraft' => __('cms.status.draft'),
            'ui' => [
                'Eyebrow Badge' => __('cms.builder.ui_eyebrow_badge'),
                'Headline' => __('cms.builder.ui_headline'),
                'Intro Text' => __('cms.builder.ui_intro_text'),
                'Hero Image' => __('cms.builder.ui_hero_image'),
                'Primary Button Label' => __('cms.builder.ui_primary_button_label'),
                'Primary Button URL' => __('cms.builder.ui_primary_button_url'),
                '#contact, /page or https://...' => __('cms.builder.ui_contact_page_or_https'),
                'Secondary Button Label' => __('cms.builder.ui_secondary_button_label'),
                'Secondary Button URL' => __('cms.builder.ui_secondary_button_url'),
                'Hero Layout' => __('cms.builder.ui_hero_layout'),
                'Split (Text + Image)' => __('cms.builder.ui_split_text_image'),
                'Centered Stack' => __('cms.builder.ui_centered_stack'),
                'Compact (No Image)' => __('cms.builder.ui_compact_no_image'),
                'Avatar Photo' => __('cms.builder.ui_avatar_photo'),
                'Name / Brand' => __('cms.builder.ui_name_brand'),
                'Badge / Role' => __('cms.builder.ui_badge_role'),
                'Bio' => __('cms.builder.ui_bio'),
                'Eyebrow' => __('cms.builder.ui_eyebrow'),
                'Heading' => __('cms.builder.ui_heading'),
                'Content' => __('cms.builder.ui_content'),
                'Image' => __('cms.builder.ui_image'),
                'Image Position' => __('cms.builder.ui_image_position'),
                'Image on Left' => __('cms.builder.ui_image_on_left'),
                'Image on Right' => __('cms.builder.ui_image_on_right'),
                'Button Label (Optional)' => __('cms.builder.ui_button_label_optional'),
                'Button URL' => __('cms.builder.ui_button_url'),
                'Section Title' => __('cms.builder.ui_section_title'),
                'Subtitle' => __('cms.builder.ui_subtitle'),
                'Columns' => __('cms.builder.ui_columns'),
                '2 Columns' => __('cms.builder.ui_2_columns'),
                '3 Columns' => __('cms.builder.ui_3_columns'),
                '4 Columns' => __('cms.builder.ui_4_columns'),
                'Column Cards' => __('cms.builder.ui_column_cards'),
                'Icon / Number' => __('cms.builder.ui_icon_number'),
                'Title' => __('cms.builder.ui_title'),
                'Description' => __('cms.builder.ui_description'),
                'Pricing Plans' => __('cms.builder.ui_pricing_plans'),
                'Plan Name' => __('cms.builder.ui_plan_name'),
                'Price' => __('cms.builder.ui_price'),
                'Badge (Optional)' => __('cms.builder.ui_badge_optional'),
                'Features List' => __('cms.builder.ui_features_list'),
                'Button Label' => __('cms.builder.ui_button_label'),
                'Highlight as Featured' => __('cms.builder.ui_highlight_as_featured'),
                'Steps' => __('cms.builder.ui_steps'),
                'Step Title' => __('cms.builder.ui_step_title'),
                '#contact, #whatsapp or /page' => __('cms.builder.ui_contact_whatsapp_or_page'),
                'Heading (Optional)' => __('cms.builder.ui_heading_optional'),
                'Figures' => __('cms.builder.ui_figures'),
                'Value' => __('cms.builder.ui_value'),
                'Label' => __('cms.builder.ui_label'),
                'Divider Style' => __('cms.builder.ui_divider_style'),
                'Clean Line' => __('cms.builder.ui_clean_line'),
                'Three Dots • • •' => __('cms.builder.ui_three_dots'),
                'Blank Space' => __('cms.builder.ui_blank_space'),
                'Eyebrow (Optional)' => __('cms.builder.ui_eyebrow_optional'),
                'Subtitle (Optional)' => __('cms.builder.ui_subtitle_optional'),
                'Formatted Content' => __('cms.builder.ui_formatted_content'),
                'Testimonials' => __('cms.builder.ui_testimonials'),
                'Quote' => __('cms.builder.ui_quote'),
                'Author' => __('cms.builder.ui_author'),
                'Location / Role' => __('cms.builder.ui_location_role'),
                'Questions' => __('cms.builder.ui_questions'),
                'Question' => __('cms.builder.ui_question'),
                'Answer' => __('cms.builder.ui_answer'),
                'Caption (Optional)' => __('cms.builder.ui_caption_optional'),
                'Click Link URL (Optional)' => __('cms.builder.ui_click_link_url_optional'),
                'Image Width' => __('cms.builder.ui_image_width'),
                'Narrow' => __('cms.builder.ui_narrow'),
                'Container Wide' => __('cms.builder.ui_container_wide'),
                'Full Bleed' => __('cms.builder.ui_full_bleed'),
                'Photo Source' => __('cms.builder.ui_photo_source'),
                'Gallery / Portfolio Module (Auto)' => __('cms.builder.ui_gallery_portfolio_module_auto'),
                'Custom Selected Photos' => __('cms.builder.ui_custom_selected_photos'),
                'Show Category Filter Buttons' => __('cms.builder.ui_show_category_filter_buttons'),
                'Custom Photos' => __('cms.builder.ui_custom_photos'),
                'Photo' => __('cms.builder.ui_photo'),
                'Category' => __('cms.builder.ui_category'),
                'YouTube or Vimeo URL' => __('cms.builder.ui_youtube_or_vimeo_url'),
                'Destination URL' => __('cms.builder.ui_destination_url'),
                'Button Style' => __('cms.builder.ui_button_style'),
                'Solid Accent' => __('cms.builder.ui_solid_accent'),
                'Outline' => __('cms.builder.ui_outline'),
                'Links Source' => __('cms.builder.ui_links_source'),
                'Bio Links Module (Auto + Click Tracking)' => __('cms.builder.ui_bio_links_module_auto_click_tracking'),
                'Custom Inline Links' => __('cms.builder.ui_custom_inline_links'),
                'Links' => __('cms.builder.ui_links'),
                'Icon Name (e.g. link, message, globe)' => __('cms.builder.ui_icon_name_e_g_link_message_globe'),
                'URL' => __('cms.builder.ui_url'),
                'Highlight Accent' => __('cms.builder.ui_highlight_accent'),
                'Show Category Filters' => __('cms.builder.ui_show_category_filters'),
                'Number of Articles' => __('cms.builder.ui_number_of_articles'),
                '3 Articles' => __('cms.builder.ui_3_articles'),
                '6 Articles' => __('cms.builder.ui_6_articles'),
                '9 Articles' => __('cms.builder.ui_9_articles'),
                'Background' => __('cms.builder.ui_background'),
                'Page Background' => __('cms.builder.ui_page_background'),
                'Subtle Tint' => __('cms.builder.ui_subtle_tint'),
                'Brand Accent' => __('cms.builder.ui_brand_accent'),
                'Dark Slate' => __('cms.builder.ui_dark_slate'),
                'Text Alignment' => __('cms.builder.ui_text_alignment'),
                'Left' => __('cms.builder.ui_left'),
                'Center' => __('cms.builder.ui_center'),
                'Right' => __('cms.builder.ui_right'),
                'Vertical Spacing' => __('cms.builder.ui_vertical_spacing'),
                'Compact' => __('cms.builder.ui_compact'),
                'Normal' => __('cms.builder.ui_normal'),
                'Spacious' => __('cms.builder.ui_spacious'),
                'Section Style' => __('cms.builder.ui_section_style'),
                'Add Item' => __('cms.builder.ui_add_item'),
                'Manage Gallery Photos' => __('cms.builder.ui_manage_gallery_photos'),
                'Manage Bio Links' => __('cms.builder.ui_manage_bio_links'),
                'Manage Shop Products' => __('cms.builder.ui_manage_shop_products'),
                'Manage News' => __('cms.builder.ui_manage_blog_news'),
                'Edit' => __('cms.builder.ui_edit'),
                'Preview' => __('cms.builder.ui_preview'),
                'You have unsaved changes. Switch page anyway?' => __('cms.builder.ui_you_have_unsaved_changes_switch_page_anyway'),
                'Failed' => __('cms.builder.ui_failed'),
                'Could not load blueprint.' => __('cms.builder.ui_could_not_load_blueprint'),
                'Save failed' => __('cms.builder.ui_save_failed'),
                'Load more' => __('cms.media.load_more'),
                'Give the page a title before saving.' => __('cms.builder.ui_title_required'),
                'Saved!' => __('cms.builder.ui_saved'),
                'Drag to reorder' => __('cms.builder.ui_drag_to_reorder'),
                'Move Up' => __('cms.builder.ui_move_up'),
                'Move Down' => __('cms.builder.ui_move_down'),
                'Delete' => __('cms.builder.ui_delete'),
                'Duplicate' => __('cms.builder.ui_duplicate'),
                'Loading media...' => __('cms.builder.ui_loading_media'),
                'No images yet. Upload one above!' => __('cms.builder.ui_no_images_yet_upload_one_above'),
                'Use Image' => __('cms.builder.ui_use_image'),
                'Could not load media library.' => __('cms.builder.ui_could_not_load_media_library'),
                'Upload failed' => __('cms.builder.ui_upload_failed'),
                'Image uploaded!' => __('cms.builder.ui_image_uploaded'),
                '/page, #contact or https://...' => __('cms.builder.ui_page_contact_or_https'),
                'Choose / Upload' => __('cms.builder.ui_choose_upload'),
                'Bold' => __('cms.builder.ui_bold'),
                'Italic' => __('cms.builder.ui_italic'),
                'Underline' => __('cms.builder.ui_underline'),
                'Heading 2' => __('cms.builder.ui_heading_2'),
                'Heading 3' => __('cms.builder.ui_heading_3'),
                'Paragraph' => __('cms.builder.ui_paragraph'),
                'Bullets' => __('cms.builder.ui_bullets'),
                'Numbers' => __('cms.builder.ui_numbers'),
                'Align Left' => __('cms.builder.ui_align_left'),
                'Align Center' => __('cms.builder.ui_align_center'),
                'Align Right' => __('cms.builder.ui_align_right'),
                'Link' => __('cms.builder.ui_link'),
                'Insert Image' => __('cms.builder.ui_insert_image'),
                ...__('cms.photo_tools'),
                'Enter URL (https://... or /page):' => __('cms.builder.ui_enter_url_https_or_page'),
                'New Feature' => __('cms.builder.ui_new_feature'),
                'Describe this benefit.' => __('cms.builder.ui_describe_this_benefit'),
                'New Plan' => __('cms.builder.ui_new_plan'),
                'Feature 1' => __('cms.builder.ui_feature_1'),
                'Feature 2' => __('cms.builder.ui_feature_2'),
                'Choose Plan' => __('cms.builder.ui_choose_plan'),
                'Next Step' => __('cms.builder.ui_next_step'),
                'Explain what happens here.' => __('cms.builder.ui_explain_what_happens_here'),
                'Projects' => __('cms.builder.ui_projects'),
                'Great experience!' => __('cms.builder.ui_great_experience'),
                'Customer Name' => __('cms.builder.ui_customer_name'),
                'New Question?' => __('cms.builder.ui_new_question'),
                'Your answer here.' => __('cms.builder.ui_your_answer_here'),
                'Photo Title' => __('cms.builder.ui_photo_title'),
                'General' => __('cms.builder.ui_general'),
                'New Link' => __('cms.builder.ui_new_link'),
            ],
        ],
    ];
@endphp

<div id="builder-app" class="builder-app">
    {{-- Top Bar --}}
    <header class="builder-topbar">
        <div class="builder-top-left">
            <a href="{{ route('admin.dashboard') }}" class="builder-back" title="{{ __('cms.nav.dashboard') }}">&lsaquo;</a>
            <div class="builder-page-meta">
                <select id="builder-page-switcher" class="builder-page-select" aria-label="{{ __('cms.builder.switch_page') }}">
                    @foreach($allPages as $p)
                        <option value="{{ route('admin.builder.edit', $p) }}" {{ $p->id === $page->id ? 'selected' : '' }}>
                            {{ $p->is_home ? __('cms.builder.home_prefix', ['title' => $p->title]) : $p->title }}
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
            <div class="builder-vp-group" role="group" aria-label="{{ __('cms.builder.viewport_preview') }}">
                <button type="button" class="builder-vp-btn is-active" data-vp="desktop" title="{{ __('cms.builder.vp_desktop') }}">{!! cms_icon('monitor', 14) !!} {{ __('cms.builder.vp_desktop') }}</button>
                <button type="button" class="builder-vp-btn" data-vp="tablet" title="{{ __('cms.builder.vp_tablet') }}">{!! cms_icon('tablet', 14) !!} {{ __('cms.builder.vp_tablet') }}</button>
                <button type="button" class="builder-vp-btn" data-vp="mobile" title="{{ __('cms.builder.vp_mobile') }}">{!! cms_icon('smartphone', 14) !!} {{ __('cms.builder.vp_mobile') }}</button>
            </div>
        </div>

        <div class="builder-top-right">
            <button type="button" id="builder-mobile-preview-btn" class="b-btn b-btn-sm builder-mobile-toggle">{!! cms_icon('eye', 14) !!} {{ __('cms.common.preview') }}</button>
            <button type="button" id="builder-undo-btn" class="b-btn b-btn-icon" title="{{ __('cms.builder.undo') }}" disabled>&#8630;</button>
            <button type="button" id="builder-redo-btn" class="b-btn b-btn-icon" title="{{ __('cms.builder.redo') }}" disabled>&#8631;</button>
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
                        <a href="{{ route('admin.design.customize') }}" class="b-btn b-btn-sm" style="width:100%;">{!! cms_icon('palette', 14) !!} {{ __('cms.nav.design') }} ({{ __('cms.builder.design_link_hint') }})</a>
                        <a href="{{ route('admin.pages.index') }}" class="b-btn b-btn-sm" style="width:100%;">{!! cms_icon('file', 14) !!} {{ __('cms.nav.pages') }}</a>
                    </div>
                </div>
            </div>
        </aside>

        {{-- Right Live Preview Canvas --}}
        <main class="builder-canvas">
            <div id="builder-frame-shell" class="builder-frame-shell vp-desktop">
                <iframe id="builder-preview-iframe" class="builder-iframe" title="{{ __('cms.builder.live_preview') }}"></iframe>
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
                    <input id="new-page-title" name="title" type="text" class="b-input" placeholder="{{ __('cms.common.eg', ['example' => __('cms.builder.new_page_examples')]) }}" required>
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
<script src="{{ cms_asset('cms-assets/photo-tools.js') }}" defer></script>
<script src="{{ cms_asset('cms-assets/builder.js') }}" defer></script>
</body>
</html>
