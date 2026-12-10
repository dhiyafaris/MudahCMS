@if(\App\Support\Cms::canInlineEdit())
    @php
        $inlineI18n = [
            'editOn' => __('cms.inline.edit_mode_on'),
            'editOff' => __('cms.inline.edit_mode_off'),
            'save' => __('cms.inline.save_changes'),
            'saving' => __('cms.inline.saving'),
            'unsaved' => __('cms.inline.unsaved_count'),
            'savedToast' => __('cms.inline.saved_toast'),
            'errorToast' => __('cms.inline.error_toast'),
            'discardedToast' => __('cms.inline.discarded_toast'),
            'hint' => __('cms.inline.click_to_edit_hint'),
            'uploading' => __('cms.inline.uploading'),
            'leaveWarning' => __('cms.inline.leave_warning'),
            'useImage' => __('cms.media.use_this_image'),
            'emptyMedia' => __('cms.media.empty'),
        ];
    @endphp
    <link rel="stylesheet" href="{{ asset('cms-assets/inline-editor.css') }}">

    <div id="cms-inline-bar"
         class="cms-bar"
         data-save-url="{{ route('cms.api.blocks.update') }}"
         data-upload-url="{{ route('cms.api.image.upload') }}"
         data-media-url="{{ route('cms.api.media.list') }}"
         data-csrf="{{ csrf_token() }}"
         data-i18n="{{ json_encode($inlineI18n) }}">
        <div class="cms-bar-inner">
            <div class="cms-bar-brand">
                <span class="cms-bar-dot"></span>
                <strong>{{ __('cms.inline.bar_label') }}</strong>
                <span id="cms-inline-hint" class="cms-bar-hint" hidden>{{ __('cms.inline.click_to_edit_hint') }}</span>
            </div>

            <div class="cms-bar-actions">
                <span id="cms-unsaved-badge" class="cms-bar-badge" hidden></span>

                <button type="button" id="cms-toggle-edit" class="cms-bar-btn cms-bar-btn-toggle">
                    {{ __('cms.inline.edit_mode_off') }}
                </button>

                <button type="button" id="cms-discard-btn" class="cms-bar-btn cms-bar-btn-ghost" hidden>
                    {{ __('cms.inline.discard') }}
                </button>

                <button type="button" id="cms-save-btn" class="cms-bar-btn cms-bar-btn-save" hidden>
                    {{ __('cms.inline.save_changes') }}
                </button>

                <a href="{{ route('admin.dashboard') }}" class="cms-bar-btn cms-bar-btn-admin">
                    {{ __('cms.inline.admin_panel') }}
                </a>
            </div>
        </div>
    </div>

    {{-- Floating RichText Mini-Toolbar --}}
    <div id="cms-richtext-toolbar" class="cms-rt-toolbar" hidden role="toolbar" aria-label="Text Formatting">
        <button type="button" data-cmd="bold" title="{{ __('cms.inline.rt_bold') }}"><strong>B</strong></button>
        <button type="button" data-cmd="italic" title="{{ __('cms.inline.rt_italic') }}"><em>I</em></button>
        <button type="button" data-cmd="underline" title="{{ __('cms.inline.rt_underline') }}"><u>U</u></button>
        <span class="cms-rt-sep" aria-hidden="true"></span>
        <button type="button" data-cmd="formatBlock" data-val="h2" title="Heading 2">H2</button>
        <button type="button" data-cmd="formatBlock" data-val="h3" title="Heading 3">H3</button>
        <button type="button" data-cmd="formatBlock" data-val="p" title="{{ __('cms.inline.rt_paragraph') }}">P</button>
        <button type="button" data-cmd="insertUnorderedList" title="{{ __('cms.inline.rt_bullet_list') }}">&bull; List</button>
        <button type="button" data-cmd="insertOrderedList" title="{{ __('cms.inline.rt_number_list') }}">1. List</button>
        <button type="button" data-cmd="formatBlock" data-val="blockquote" title="{{ __('cms.inline.rt_quote') }}">&ldquo;&rdquo;</button>
        <span class="cms-rt-sep" aria-hidden="true"></span>
        <button type="button" data-cmd="align" data-val="left" title="{{ __('cms.inline.rt_align_left') }}">L</button>
        <button type="button" data-cmd="align" data-val="center" title="{{ __('cms.inline.rt_align_center') }}">C</button>
        <button type="button" data-cmd="align" data-val="right" title="{{ __('cms.inline.rt_align_right') }}">R</button>
        <button type="button" data-cmd="align" data-val="justify" title="{{ __('cms.inline.rt_align_justify') }}">J</button>
        <span class="cms-rt-sep" aria-hidden="true"></span>
        <button type="button" data-cmd="createLink" title="{{ __('cms.inline.rt_link') }}">{{ __('cms.inline.rt_link') }}</button>
        <button type="button" data-cmd="insertImage" title="{{ __('cms.inline.rt_image') }}">🖼️ {{ __('cms.inline.rt_image') }}</button>
        <button type="button" data-cmd="removeFormat" title="{{ __('cms.inline.rt_clear') }}">&times;</button>
    </div>

    {{-- Inline Image Swap Modal --}}
    <div id="cms-image-modal" class="cms-modal-backdrop" hidden>
        <div class="cms-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="cms-image-modal-title">
            <div class="cms-modal-header">
                <h3 id="cms-image-modal-title">{{ __('cms.inline.image_modal_title') }}</h3>
                <button type="button" id="cms-image-modal-close" class="cms-modal-close" aria-label="Close">&times;</button>
            </div>
            <div class="cms-modal-tabs">
                <button type="button" class="cms-tab-btn is-active" data-tab="upload">{{ __('cms.inline.image_upload_tab') }}</button>
                <button type="button" class="cms-tab-btn" data-tab="library">{{ __('cms.inline.image_library_tab') }}</button>
            </div>
            <div class="cms-modal-body">
                <div id="cms-tab-upload" class="cms-tab-panel is-active">
                    <div class="cms-upload-box">
                        <input type="file" id="cms-inline-file-input" accept="image/jpeg,image/png,image/webp,image/gif">
                        <p class="cms-upload-help">{{ __('cms.media.upload_help') }}</p>
                        <button type="button" id="cms-inline-upload-btn" class="cms-bar-btn cms-bar-btn-save">
                            {{ __('cms.media.upload_btn') }}
                        </button>
                        <p id="cms-inline-upload-status" class="cms-upload-status"></p>
                    </div>
                </div>
                <div id="cms-tab-library" class="cms-tab-panel" hidden>
                    <div id="cms-inline-media-grid" class="cms-media-grid"></div>
                </div>
            </div>
        </div>
    </div>

    <div id="cms-toast" class="cms-toast" role="status" aria-live="polite" hidden></div>

    <script src="{{ asset('cms-assets/inline-editor.js') }}" defer></script>
@endif
