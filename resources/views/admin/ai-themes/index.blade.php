@extends('admin.layouts.app')

@section('title', __('cms.nav.ai_studio'))

@section('content')
    @php
        $currentTab = $activeTab ?? 'themes';
    @endphp

    <div class="page-header">
        <div>
            <h1 class="page-title">{!! cms_icon('sparkles', 22) !!} {{ __('cms.nav.ai_studio') }}</h1>
            <p class="page-subtitle">{{ __('cms.ai.studio_subtitle') }}</p>
        </div>
        <div class="btn-group">
            <a href="{{ route('admin.themes.index') }}" class="btn btn-secondary">{{ __('cms.nav.themes') }}</a>
            <a href="{{ route('admin.addons.index') }}" class="btn btn-secondary">{{ __('cms.nav.addons') }}</a>
            <a href="{{ route('admin.revisions.index') }}" class="btn btn-secondary">{{ __('cms.nav.revisions') }}</a>
        </div>
    </div>

    <div class="card" style="margin-bottom:20px;">
        <div class="card-body" style="padding:10px 14px;display:flex;flex-wrap:wrap;gap:8px;" role="tablist" aria-label="{{ __('cms.ai.studio_mode_aria') }}">
            <button type="button" role="tab" data-ai-tab-btn="themes" aria-selected="{{ $currentTab === 'themes' ? 'true' : 'false' }}" class="btn {{ $currentTab === 'themes' ? 'btn-primary' : 'btn-secondary' }}">
                {!! cms_icon('palette', 15) !!} {{ __('cms.ai.tab_themes') }}
            </button>
            <button type="button" role="tab" data-ai-tab-btn="addons" aria-selected="{{ $currentTab === 'addons' ? 'true' : 'false' }}" class="btn {{ $currentTab === 'addons' ? 'btn-primary' : 'btn-secondary' }}">
                {!! cms_icon('puzzle', 15) !!} {{ __('cms.ai.tab_addons') }}
            </button>
        </div>
    </div>

    @include('admin.partials.jump-nav')

    {{-- Shared BYOK AI Provider Configuration (Accessible in both AI Theme Studio & AI Add-on Studio) --}}
    <details class="card" id="ai-provider-card" {{ ! $aiConfig['has_key'] ? 'open' : '' }} data-jump="{{ __('cms.jump.ai_key') }}">
        <summary class="card-header" style="cursor:pointer;list-style:none;user-select:none;">
            <div style="display:flex;flex-direction:column;gap:2px;">
                <h2 class="card-title" style="display:flex;align-items:center;gap:8px;">
                    {!! cms_icon('key', 16) !!} {{ __('cms.ai.provider_heading') }}
                </h2>
                <span style="font-size:0.82rem;color:var(--text-muted);font-weight:400;">{{ __('cms.ai.provider_shared_note') }}</span>
            </div>
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;">
                <span class="badge {{ $aiConfig['has_key'] ? 'badge-success' : 'badge-warning' }}">
                    {{ $aiConfig['has_key'] ? __('cms.ai.key_configured', ['provider' => $providers[$aiConfig['provider']]['label'] ?? $aiConfig['provider']]) : __('cms.ai.key_missing') }}
                </span>
                <span class="btn btn-secondary btn-sm">{{ __('cms.ai.provider_toggle_btn') }}</span>
            </div>
        </summary>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.ai-themes.provider') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="return_tab" id="ai-provider-return-tab" value="{{ $currentTab }}">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="ai_provider">{{ __('cms.ai.field_provider') }}</label>
                        <select id="ai_provider" name="ai_provider" class="form-select">
                            @foreach($providers as $pKey => $pDef)
                                <option value="{{ $pKey }}" data-default-model="{{ $pDef['default_model'] }}" {{ old('ai_provider', $aiConfig['provider']) === $pKey ? 'selected' : '' }}>
                                    {{ $pDef['label'] }} {{ __('cms.ai.default_model_hint', ['model' => $pDef['default_model']]) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="ai_model">{{ __('cms.ai.field_model') }}</label>
                        <input id="ai_model" type="text" name="ai_model" value="{{ old('ai_model', $aiConfig['model']) }}" class="form-control" required>
                        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:8px;">
                            <button type="button" id="ai-models-btn" class="btn btn-secondary btn-sm" data-url="{{ route('admin.ai-themes.models') }}">{{ __('cms.ai.models_btn') }}</button>
                            <span id="ai-models-status" class="form-help" role="status" style="margin:0;overflow-wrap:anywhere;"></span>
                        </div>
                        <select id="ai-models-list" class="form-select" style="margin-top:8px;" aria-label="{{ __('cms.ai.models_choose') }}" hidden></select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="ai_api_key">{{ __('cms.ai.field_api_key') }}</label>
                        <input id="ai_api_key" type="password" name="ai_api_key" class="form-control" placeholder="{{ $aiConfig['has_key'] ? '•••••••••••••••• '.__('cms.ai.api_key_saved_placeholder') : __('cms.ai.api_key_placeholder') }}" autocomplete="off">
                        <span class="form-help">{{ __('cms.ai.field_api_key_help') }}</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="ai_base_url">{{ __('cms.ai.field_base_url') }}</label>
                        <input id="ai_base_url" type="url" name="ai_base_url" value="{{ old('ai_base_url', $aiConfig['base_url']) }}" class="form-control" placeholder="https://api.groq.com/openai/v1/chat/completions">
                    </div>
                </div>
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;">
                    @if($aiConfig['has_key'])
                        <label style="display:flex;align-items:center;gap:8px;color:#b91c1c;cursor:pointer;">
                            <input type="checkbox" name="clear_key" value="1">
                            <span>{{ __('cms.ai.clear_key_label') }}</span>
                        </label>
                    @else
                        <span></span>
                    @endif
                    <button type="submit" class="btn btn-primary">{{ __('cms.common.save') }}</button>
                </div>
            </form>
        </div>
    </details>

    @if(session('ai_model_switched'))
        <div class="alert alert-warning" role="status">{{ session('ai_model_switched') }}</div>
    @endif

    <div data-ai-tab-panel="themes" {{ $currentTab === 'themes' ? '' : 'hidden' }}>
    @if(session('ai_preview_slug'))
        @php
            $previewSlug = (string) session('ai_preview_slug');
            $previewWarnings = \App\Support\ThemeTemplateCheck::forTheme($previewSlug);
        @endphp
        @if($previewWarnings)
        <div class="alert alert-warning" role="status">
            {{ __('cms.studio.check_intro') }}
            <ul>
                @foreach($previewWarnings as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <div class="card" style="border:2px solid #10b981;background:#ecfdf5;">
            <div class="card-body" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;">
                <div>
                    <strong>{{ __('cms.ai.ready_banner', ['slug' => $previewSlug]) }}</strong>
                    <div style="font-size:0.88rem;color:#065f46;">{{ __('cms.ai.ready_banner_help') }}</div>
                </div>
                <div class="btn-group">
                    <a href="{{ route('home', ['preview_theme' => $previewSlug]) }}" target="_blank" rel="noopener" class="btn btn-primary btn-sm">
                        {!! cms_icon('eye', 14) !!} {{ __('cms.ai.preview_live') }} {!! cms_icon('arrow-up-right', 13) !!}
                    </a>
                    <form method="POST" action="{{ route('admin.themes.activate', $previewSlug) }}" @if($previewWarnings) data-confirm="{{ __('cms.studio.activate_confirm', ['count' => count($previewWarnings)]) }}" @endif>
                        @csrf
                        @if($previewWarnings)
                            <input type="hidden" name="confirm_warnings" value="1">
                        @endif
                        <button type="submit" class="btn btn-success btn-sm">{{ __('cms.ai.publish_live') }}</button>
                    </form>
                </div>
            </div>
        </div>
    @endif

    @if(session('new_ai_token'))
        @php
            $plainToken = (string) session('new_ai_token');
            $mcpConfigJson = json_encode([
                'mcpServers' => [
                    'mudah-cms' => [
                        'url' => $mcpEndpoint,
                        'headers' => [
                            'Authorization' => 'Bearer '.$plainToken,
                        ],
                    ],
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        @endphp
        <div class="card" style="border:2px solid #2563eb;background:#eff6ff;">
            <div class="card-header">
                <h2 class="card-title">{!! cms_icon('key', 16) !!} {{ __('cms.ai.new_token_heading') }}</h2>
            </div>
            <div class="card-body">
                <p style="margin-top:0;color:#1e3a8a;">{{ __('cms.ai.new_token_warning') }}</p>
                <div style="display:flex;gap:8px;align-items:center;margin-bottom:14px;">
                    <input id="ai-new-token-value" type="text" readonly value="{{ $plainToken }}" class="form-control" style="font-family:monospace;font-weight:700;">
                    <button type="button" class="btn btn-primary btn-sm" data-copy-from="#ai-new-token-value" data-copied-label="{{ __('cms.common.copied') }}">{{ __('cms.ai.copy_token_btn') }}</button>
                </div>

                <label class="form-label" for="ai-mcp-config">{{ __('cms.ai.mcp_config_label') }}</label>
                <textarea id="ai-mcp-config" readonly class="form-textarea" rows="10" style="font-family:monospace;font-size:0.84rem;">{{ $mcpConfigJson }}</textarea>
                <button type="button" class="btn btn-secondary btn-sm" style="margin-top:8px;" data-copy-from="#ai-mcp-config" data-copied-label="{{ __('cms.common.copied') }}">{{ __('cms.ai.copy_mcp_btn') }}</button>
            </div>
        </div>
    @endif

    {{-- Section 1: BYOK AI Theme Designer & Iterative Refiner --}}
    <div class="card" id="theme-ai" data-jump="{{ __('cms.jump.ai_own') }}">
        <div class="card-header">
            <h2 class="card-title">1. {{ __('cms.ai.byok_heading') }}</h2>
            <span class="badge {{ $aiConfig['has_key'] ? 'badge-success' : 'badge-warning' }}">
                {{ $aiConfig['has_key'] ? __('cms.ai.key_configured', ['provider' => $providers[$aiConfig['provider']]['label'] ?? $aiConfig['provider']]) : __('cms.ai.key_missing') }}
            </span>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.ai-themes.generate') }}" data-ai-loading-form="theme">
                @csrf
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="slug">{{ __('cms.ai.field_slug') }}</label>
                        <input id="slug" type="text" name="slug" value="{{ old('slug', 'ai-custom-theme') }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => 'kopi-minimal']) }}" required>
                        <span class="form-help">{{ __('cms.ai.field_slug_help') }}</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="author">{{ __('cms.ai.field_author') }}</label>
                        <input id="author" type="text" name="author" value="{{ old('author', $defaultAuthor) }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => 'DhiyaFaris Studio']) }}">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="target_mode">{{ __('cms.ai.field_mode') }}</label>
                        <select id="target_mode" name="target_mode" class="form-select">
                            @foreach($modes as $modeSlug => $modeDef)
                                <option value="{{ $modeSlug }}" {{ old('target_mode', $currentMode) === $modeSlug ? 'selected' : '' }}>
                                    {{ __($modeDef['label_key']) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="refine_slug">{{ __('cms.ai.field_refine') }}</label>
                        <select id="refine_slug" name="refine_slug" class="form-select">
                            <option value="">— {{ __('cms.ai.create_fresh') }} —</option>
                            {{-- Any theme can be the starting point; the result is always saved under a new name. --}}
                            @foreach($themes as $cSlug => $cTheme)
                                <option value="{{ $cSlug }}" {{ old('refine_slug') === $cSlug ? 'selected' : '' }}>
                                    {{ $cTheme['name'] }} ({{ $cSlug }})
                                </option>
                            @endforeach
                        </select>
                        <span class="form-help">{{ __('cms.ai.field_refine_help') }}</span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="ai-prompt-input">{{ __('cms.ai.field_prompt') }}</label>
                    <textarea id="ai-prompt-input" name="prompt" class="form-textarea" rows="4" placeholder="{{ __('cms.ai.prompt_placeholder') }}" required>{{ old('prompt') }}</textarea>
                    <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;">
                        <button type="button" class="btn btn-secondary btn-sm" data-fill="{&quot;#ai-prompt-input&quot;: &quot;Minimalist Malaysian artisan coffee shop landing page with warm cream background, deep espresso brown accents, crisp serif headings, and clear WhatsApp CTA.&quot;}">{{ __('cms.ai.preset_kopi') }}</button>
                        <button type="button" class="btn btn-secondary btn-sm" data-fill="{&quot;#ai-prompt-input&quot;: &quot;Elegant modern dark-mode tech creator Link-in-Bio page with electric indigo accents, glass-feel link cards, and smooth hover animations.&quot;}">{{ __('cms.ai.preset_dark_tech') }}</button>
                        <button type="button" class="btn btn-secondary btn-sm" data-fill="{&quot;#ai-prompt-input&quot;: &quot;Clean luxury Malay wedding photography portfolio gallery with soft champagne tint, sharp photo grid, and minimalist serif typography.&quot;}">{{ __('cms.ai.preset_wedding') }}</button>
                    </div>
                </div>

                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;">
                    <label style="display:flex;align-items:center;gap:8px;font-weight:600;cursor:pointer;">
                        <input type="checkbox" name="publish_now" value="1" {{ old('publish_now') ? 'checked' : '' }}>
                        <span>{{ __('cms.ai.publish_now_label') }}</span>
                    </label>
                    <button type="submit" class="btn btn-primary">{!! cms_icon('sparkles', 15) !!} {{ __('cms.ai.generate_btn') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Section 2: Free Copy-Paste Mode (No API Key Needed) --}}
    <div class="card" id="theme-paste" data-jump="{{ __('cms.jump.ai_paste') }}">
        <div class="card-header">
            <h2 class="card-title">2. {{ __('cms.ai.copypaste_heading') }}</h2>
            <span class="badge badge-success">{{ __('cms.ai.badge_free_no_key') }}</span>
        </div>
        <div class="card-body">
            <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.ai.copypaste_help') }}</p>

            <form method="POST" action="{{ route('admin.ai-themes.import-json') }}" data-ai-loading-form="import">
                @csrf
                <div class="form-grid" style="margin-bottom:10px;">
                    <div class="form-group">
                        <label class="form-label" for="cp-slug">{{ __('cms.ai.field_slug') }}</label>
                        <input id="cp-slug" type="text" name="import_slug" class="form-control" value="{{ old('import_slug', 'ai-custom-theme') }}" placeholder="{{ __('cms.common.eg', ['example' => 'bold-gothic']) }}">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="cp-author">{{ __('cms.ai.field_author') }}</label>
                        <input id="cp-author" type="text" name="import_author" class="form-control" value="{{ old('import_author', $defaultAuthor) }}" placeholder="{{ __('cms.common.eg', ['example' => 'DhiyaFaris Studio']) }}">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="cp-idea">{{ __('cms.ai.field_prompt') }}</label>
                    <input id="cp-idea" type="text" class="form-control" value="Design a modern, clean, mobile-friendly Malaysian business theme with warm minimal aesthetics." placeholder="{{ __('cms.ai.idea_placeholder') }}">
                </div>

                <div class="form-group">
                    <label class="form-label" for="ai-copy-prompt">{{ __('cms.ai.step_copy_prompt') }}</label>
                    <textarea id="ai-copy-prompt" readonly class="form-textarea" rows="6" style="font-family:monospace;font-size:0.8rem;">{{ $copyPrompt }}</textarea>
                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:8px;">
                        <button type="button" id="ai-copy-prompt-btn" class="btn btn-secondary btn-sm">
                            {!! cms_icon('copy', 14) !!} <span>{{ __('cms.ai.copy_prompt_btn') }}</span>
                        </button>
                        <span id="ai-copy-feedback" style="font-size:0.84rem;font-weight:600;color:#059669;display:none;">{{ __('cms.common.copied') }}</span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="bundle_json">{{ __('cms.ai.step_paste_json') }}</label>
                    <textarea id="bundle_json" name="bundle_json" class="form-textarea" rows="7" style="font-family:monospace;font-size:0.84rem;" placeholder="{{ __('cms.ai.bundle_placeholder') }}" required>{{ old('bundle_json') }}</textarea>
                    <span class="form-help">{{ __('cms.ai.paste_tip') }}</span>
                </div>
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" name="publish_now" value="1">
                        <span>{{ __('cms.ai.publish_now_label') }}</span>
                    </label>
                    <button type="submit" class="btn btn-primary">{{ __('cms.ai.import_btn') }}</button>
                </div>
            </form>
        </div>
    </div>

    <script nonce="{{ cms_csp_nonce() }}">
    (function () {
        var slugEl = document.getElementById('cp-slug');
        var authorEl = document.getElementById('cp-author');
        var ideaEl = document.getElementById('cp-idea');
        var promptEl = document.getElementById('ai-copy-prompt');
        var copyBtn = document.getElementById('ai-copy-prompt-btn');
        var feedback = document.getElementById('ai-copy-feedback');
        if (!slugEl || !ideaEl || !promptEl) return;

        var template = promptEl.value;
        var defaultSlug = 'ai-custom-theme';
        var defaultAuthor = authorEl ? (authorEl.value || 'Custom Studio') : 'Custom Studio';
        var defaultIdea = 'Design a modern, clean, mobile-friendly Malaysian business theme with warm minimal aesthetics.';

        function rebuildPrompt() {
            var s = (slugEl.value || '').toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/^-+|-+$/g, '') || defaultSlug;
            var a = (authorEl && authorEl.value ? authorEl.value : '').replace(/[\r\n"]+/g, ' ').trim() || 'Custom Studio';
            var idea = (ideaEl.value || '').trim() || defaultIdea;
            promptEl.value = template
                .split(defaultSlug).join(s)
                .split(defaultAuthor).join(a)
                .replace(defaultIdea, idea);
        }

        slugEl.addEventListener('input', rebuildPrompt);
        if (authorEl) authorEl.addEventListener('input', rebuildPrompt);
        ideaEl.addEventListener('input', rebuildPrompt);

        if (copyBtn) {
            copyBtn.addEventListener('click', function () {
                var text = promptEl.value;
                var done = function () {
                    if (feedback) {
                        feedback.style.display = 'inline';
                        setTimeout(function () { feedback.style.display = 'none'; }, 2200);
                    }
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done).catch(function () {
                        promptEl.select();
                        document.execCommand('copy');
                        done();
                    });
                } else {
                    promptEl.select();
                    document.execCommand('copy');
                    done();
                }
            });
        }
    })();
    </script>

    {{-- Section 3: External AI Connector (Scoped Bearer Tokens + REST / MCP Endpoints) --}}
    <div class="card" id="ai-agents" data-jump="{{ __('cms.jump.ai_agents') }}">
        <div class="card-header">
            <h2 class="card-title">3. {{ __('cms.ai.external_heading') }}</h2>
            <span class="badge badge-neutral">REST + MCP JSON-RPC 2.0</span>
        </div>
        <div class="card-body">
            <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.ai.external_help') }}</p>

            <div style="background:#f8fafc;border:1px solid var(--border);border-radius:10px;padding:14px;margin-bottom:18px;font-size:0.88rem;">
                <div><strong>{{ __('cms.ai.endpoint_mcp') }}:</strong> <code>POST {{ $mcpEndpoint }}</code></div>
                <div style="margin-top:4px;"><strong>{{ __('cms.ai.endpoint_rest_spec') }}:</strong> <code>GET {{ $apiBaseUrl }}/theme-spec</code></div>
                <div style="margin-top:4px;"><strong>{{ __('cms.ai.endpoint_rest_save') }}:</strong> <code>POST {{ $apiBaseUrl }}/themes</code> &middot; <code>POST {{ $apiBaseUrl }}/themes/{slug}/publish</code></div>
            </div>

            <form method="POST" action="{{ route('admin.ai-themes.tokens.create') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-bottom:18px;">
                @csrf
                <div style="flex:1;min-width:220px;">
                    <label class="form-label" for="token_name">{{ __('cms.ai.token_name_label') }}</label>
                    <input id="token_name" type="text" name="token_name" value="{{ old('token_name') }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => 'Claude Desktop / Cursor AI']) }}" required>
                </div>
                <div style="min-width:200px;">
                    <label class="form-label" for="theme_slugs">{{ __('cms.ai.token_slugs_label') }}</label>
                    <input id="theme_slugs" type="text" name="theme_slugs" value="{{ old('theme_slugs') }}" class="form-control" placeholder="{{ __('cms.ai.token_slugs_placeholder') }}" maxlength="500">
                </div>
                <div style="min-width:150px;">
                    <label class="form-label" for="expires_in">{{ __('cms.ai.token_expiry_label') }}</label>
                    <select id="expires_in" name="expires_in" class="form-control">
                        @foreach(\App\Models\AiApiToken::EXPIRY_CHOICES as $choice)
                            <option value="{{ $choice }}" @selected($choice === old('expires_in', \App\Models\AiApiToken::DEFAULT_EXPIRY))>{{ __('cms.ai.token_expiry_'.$choice) }}</option>
                        @endforeach
                    </select>
                </div>
                <label style="display:flex;align-items:center;gap:6px;padding-bottom:10px;cursor:pointer;">
                    <input type="hidden" name="allow_publish" value="0">
                    <input type="checkbox" name="allow_publish" value="1" @checked(old('allow_publish'))>
                    <span>{{ __('cms.ai.allow_publish_label') }}</span>
                </label>
                <div style="min-width:220px;">
                    <label class="form-label" for="current_password">{{ __('cms.security.confirm_password_label') }}</label>
                    <input id="current_password" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
                </div>
                <button type="submit" class="btn btn-primary">{{ __('cms.ai.create_token_btn') }}</button>
            </form>

            @if($tokens->isEmpty())
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.ai.no_tokens') }}</p>
            @else
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>{{ __('cms.common.name') }}</th>
                                <th>{{ __('cms.ai.col_token_prefix') }}</th>
                                <th>{{ __('cms.ai.col_abilities') }}</th>
                                <th>{{ __('cms.ai.col_last_used') }}</th>
                                <th>{{ __('cms.ai.token_expires_col') }}</th>
                                <th>{{ __('cms.common.status') }}</th>
                                <th>{{ __('cms.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($tokens as $tok)
                                <tr>
                                    <td><strong>{{ $tok->name }}</strong></td>
                                    <td><code>{{ $tok->token_prefix }}</code></td>
                                    <td>
                                        <code>{{ implode(', ', (array) $tok->abilities) }}</code>
                                        <div style="font-size:0.8rem;color:var(--text-muted);margin-top:2px;">{{ __('cms.ai.token_slugs_col') }}: {{ $tok->theme_slugs ? implode(', ', (array) $tok->theme_slugs) : __('cms.ai.token_slugs_any') }}</div>
                                    </td>
                                    <td>{{ $tok->last_used_at ? $tok->last_used_at->diffForHumans() : __('cms.ai.never_used') }}</td>
                                    <td>{{ $tok->expires_at ? \App\Support\Cms::localTime($tok->expires_at)->format('Y-m-d') : __('cms.ai.token_expiry_never') }}</td>
                                    <td>
                                        @if($tok->revoked_at)
                                            <span class="badge badge-danger">{{ __('cms.ai.token_revoked_badge') }}</span>
                                        @elseif($tok->isExpired())
                                            <span class="badge badge-danger">{{ __('cms.ai.token_expired') }}</span>
                                        @else
                                            <span class="badge badge-success">{{ __('cms.status.active') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if(!$tok->revoked_at)
                                            <form method="POST" action="{{ route('admin.ai-themes.tokens.revoke', $tok) }}" data-confirm="{{ __('cms.ai.confirm_revoke') }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.ai.revoke_btn') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- Section 5: Installed Themes Quick Draft Preview & Publish --}}
    <div class="card" id="installed-themes" data-jump="{{ __('cms.jump.ai_themes') }}">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.ai.preview_list_heading') }}</h2>
        </div>
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>{{ __('cms.studio.col_theme') }}</th>
                        <th>{{ __('cms.common.status') }}</th>
                        <th>{{ __('cms.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($themes as $tSlug => $tMeta)
                        <tr>
                            <td>
                                <strong>{{ $tMeta['name'] }}</strong> <code>themes/{{ $tSlug }}</code>
                                <div style="font-size:0.84rem;color:var(--text-muted);">{{ $tMeta['description'] }}</div>
                            </td>
                            <td>
                                @if($tMeta['is_active'])
                                    <span class="badge badge-success">{{ __('cms.studio.active_badge') }}</span>
                                @elseif($tMeta['is_valid'])
                                    <span class="badge badge-neutral">{{ __('cms.studio.safe_badge') }}</span>
                                @else
                                    <span class="badge badge-danger">{{ __('cms.studio.invalid_badge') }}</span>
                                @endif
                            </td>
                            <td>
                                <div class="btn-group">
                                    @if($tMeta['is_valid'])
                                        <a href="{{ route('home', ['preview_theme' => $tSlug]) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                                            {!! cms_icon('eye', 14) !!} {{ __('cms.ai.preview_live') }}
                                        </a>
                                    @endif
                                    @if(!$tMeta['is_active'] && $tMeta['is_valid'])
                                        <form method="POST" action="{{ route('admin.themes.activate', $tSlug) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-primary btn-sm">{{ __('cms.ai.publish_live') }}</button>
                                        </form>
                                    @endif
                                    <a href="{{ route('admin.themes.editor', $tSlug) }}" class="btn btn-secondary btn-sm">{{ __('cms.studio.open_editor') }}</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    </div>{{-- /Tab 1: AI Theme Studio --}}

    {{-- Tab 2: AI Add-on Studio (Zero-PHP & Zero-JS Sandboxed Add-ons) --}}
    <div data-ai-tab-panel="addons" {{ $currentTab === 'addons' ? '' : 'hidden' }}>
        @if(session('ai_addon_slug'))
            @php($newAddonSlug = (string) session('ai_addon_slug'))
            <div class="card" style="border:2px solid #10b981;background:#ecfdf5;">
                <div class="card-body" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;">
                    <div>
                        <strong>{{ __('cms.ai.addon_ready_banner', ['slug' => $newAddonSlug]) }}</strong>
                        <div style="font-size:0.88rem;color:#065f46;">{{ __('cms.ai.addon_ready_help', ['slug' => $newAddonSlug]) }}</div>
                    </div>
                    <div class="btn-group">
                        <a href="{{ route('admin.addons.settings', $newAddonSlug) }}" class="btn btn-primary btn-sm">{{ __('cms.studio.configure') }}</a>
                        <a href="{{ route('admin.addons.editor', $newAddonSlug) }}" class="btn btn-secondary btn-sm">{{ __('cms.studio.open_editor') }}</a>
                    </div>
                </div>
            </div>
        @endif

        {{-- Section A: BYOK AI Add-on Generator --}}
        <div class="card" id="addon-ai" data-jump="{{ __('cms.jump.ai_own') }}">
            <div class="card-header">
                <h2 class="card-title">1. {{ __('cms.ai.addon_byok_heading') }}</h2>
                <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                    <span class="badge {{ $aiConfig['has_key'] ? 'badge-success' : 'badge-warning' }}">
                        {{ $aiConfig['has_key'] ? __('cms.ai.key_configured', ['provider' => $providers[$aiConfig['provider']]['label'] ?? $aiConfig['provider']]) : __('cms.ai.key_missing') }}
                    </span>
                    <span class="badge badge-success">Zero-PHP &bull; Zero-JS</span>
                </div>
            </div>
            <div class="card-body">
                <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.ai.addon_byok_desc') }}</p>
                <form method="POST" action="{{ route('admin.ai-addons.generate') }}" data-ai-loading-form="addon">
                    @csrf
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label" for="addon_slug">{{ __('cms.ai.addon_field_slug') }}</label>
                            <input id="addon_slug" type="text" name="addon_slug" value="{{ old('addon_slug', 'ai-custom-addon') }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => 'business-hours-card']) }}" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="addon_author">{{ __('cms.ai.addon_field_author') }}</label>
                            <input id="addon_author" type="text" name="addon_author" value="{{ old('addon_author', $defaultAuthor) }}" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="addon_slot">{{ __('cms.ai.addon_field_slot') }}</label>
                            <select id="addon_slot" name="addon_slot" class="form-select">
                                @foreach($slotOptions as $slotKey => $slotLabel)
                                    <option value="{{ $slotKey }}" {{ old('addon_slot', 'body_end') === $slotKey ? 'selected' : '' }}>{{ $slotLabel }}</option>
                                @endforeach
                            </select>
                            <span class="form-help">{{ __('cms.ai.addon_slot_help') }}</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="ai-addon-prompt-input">{{ __('cms.ai.addon_field_prompt') }}</label>
                        <textarea id="ai-addon-prompt-input" name="addon_prompt" class="form-textarea" rows="4" placeholder="{{ __('cms.ai.addon_prompt_placeholder') }}" required>{{ old('addon_prompt') }}</textarea>
                        <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;">
                            <button type="button" class="btn btn-secondary btn-sm" data-fill="{&quot;#ai-addon-prompt-input&quot;: &quot;Build a clean Business Operating Hours &amp; Location card with configurable opening hours, phone, and WhatsApp button using pure HTML and CSS.&quot;, &quot;#addon_slot&quot;: &quot;footer_top&quot;}">{{ __('cms.ai.preset_hours_card') }}</button>
                            <button type="button" class="btn btn-secondary btn-sm" data-fill="{&quot;#ai-addon-prompt-input&quot;: &quot;Create a sleek promotional discount ribbon banner for the top of the page (body_start) with configurable promo text, badge label, and accent color.&quot;, &quot;#addon_slot&quot;: &quot;body_start&quot;}">{{ __('cms.ai.preset_promo_ribbon') }}</button>
                            <button type="button" class="btn btn-secondary btn-sm" data-fill="{&quot;#ai-addon-prompt-input&quot;: &quot;Design a minimalist Trust Badges &amp; Guarantees strip (Halal Certified, Fast Delivery, 100% Local Support) with editable titles and descriptions using inline stroke SVGs.&quot;, &quot;#addon_slot&quot;: &quot;footer_top&quot;}">{{ __('cms.ai.preset_trust_badges') }}</button>
                        </div>
                    </div>

                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;">
                        <label style="display:flex;align-items:center;gap:8px;font-weight:600;cursor:pointer;">
                            <input type="checkbox" name="enable_now" value="1" {{ cms_ticked('enable_now', true, 'addon_prompt') ? 'checked' : '' }}>
                            <span>{{ __('cms.ai.addon_enable_now') }}</span>
                        </label>
                        <button type="submit" class="btn btn-primary">{!! cms_icon('sparkles', 15) !!} {{ __('cms.ai.addon_generate_btn') }}</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Section B: Free Copy-Paste AI Add-on Mode --}}
        <div class="card" id="addon-paste" data-jump="{{ __('cms.jump.ai_paste') }}">
            <div class="card-header">
                <h2 class="card-title">2. {{ __('cms.ai.addon_copypaste_heading') }}</h2>
                <span class="badge badge-success">{{ __('cms.ai.badge_free_no_key') }}</span>
            </div>
            <div class="card-body">
                <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.ai.addon_copypaste_desc') }}</p>
                <form method="POST" action="{{ route('admin.ai-addons.import') }}" data-ai-loading-form="import">
                    @csrf
                    <div class="form-grid" style="margin-bottom:10px;">
                        <div class="form-group">
                            <label class="form-label" for="cp-addon-slug">{{ __('cms.ai.addon_field_slug') }}</label>
                            <input id="cp-addon-slug" type="text" name="import_addon_slug" class="form-control" value="{{ old('import_addon_slug', 'ai-custom-addon') }}" placeholder="{{ __('cms.common.eg', ['example' => 'business-hours']) }}">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="cp-addon-author">{{ __('cms.ai.addon_field_author') }}</label>
                            <input id="cp-addon-author" type="text" name="import_addon_author" class="form-control" value="{{ old('import_addon_author', $defaultAuthor) }}">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="cp-addon-slot">{{ __('cms.ai.addon_field_slot') }}</label>
                            <select id="cp-addon-slot" class="form-select">
                                @foreach($slotOptions as $slotKey => $slotLabel)
                                    <option value="{{ $slotKey }}" {{ $slotKey === 'shortcode' ? 'selected' : '' }}>{{ $slotLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="cp-addon-idea">{{ __('cms.ai.addon_field_prompt') }}</label>
                        <input id="cp-addon-idea" type="text" class="form-control" value="Build a clean Business Operating Hours & Location card with a subtle open-hours badge and WhatsApp quick link.">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="ai-addon-copy-prompt">{{ __('cms.ai.step_copy_prompt') }}</label>
                        <textarea id="ai-addon-copy-prompt" readonly class="form-textarea" rows="6" style="font-family:monospace;font-size:0.8rem;">{{ $addonCopyPrompt }}</textarea>
                        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:8px;">
                            <button type="button" id="ai-addon-copy-btn" class="btn btn-secondary btn-sm">
                                {!! cms_icon('copy', 14) !!} <span>{{ __('cms.ai.copy_prompt_btn') }}</span>
                            </button>
                            <span id="ai-addon-copy-feedback" style="font-size:0.84rem;font-weight:600;color:#059669;display:none;">{{ __('cms.common.copied') }}</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="addon_bundle">{{ __('cms.ai.addon_paste_label') }}</label>
                        <textarea id="addon_bundle" name="addon_bundle" class="form-textarea" rows="7" style="font-family:monospace;font-size:0.84rem;" placeholder="{{ __('cms.ai.addon_bundle_placeholder') }}" required>{{ old('addon_bundle') }}</textarea>
                    </div>

                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;">
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="checkbox" name="enable_now" value="1" checked>
                            <span>{{ __('cms.ai.addon_enable_now') }}</span>
                        </label>
                        <button type="submit" class="btn btn-primary">{{ __('cms.ai.addon_import_btn') }}</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Section C: Installed Add-ons Quick Overview --}}
        <div class="card" id="installed-addons" data-jump="{{ __('cms.jump.ai_addons') }}">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.ai.addon_list_heading') }}</h2>
                <a href="{{ route('admin.addons.index') }}" class="btn btn-secondary btn-sm">{{ __('cms.nav.addons') }} &rarr;</a>
            </div>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>{{ __('cms.studio.col_addon') }}</th>
                            <th>{{ __('cms.studio.col_slots') }}</th>
                            <th>{{ __('cms.common.status') }}</th>
                            <th>{{ __('cms.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($addons as $aSlug => $aMeta)
                            <tr>
                                <td>
                                    <strong>{{ $aMeta['name'] }}</strong> <code>addons/{{ $aSlug }}</code>
                                    <div style="font-size:0.84rem;color:var(--text-muted);">{{ $aMeta['description'] }}</div>
                                </td>
                                <td>
                                    @foreach($aMeta['slots'] as $sName)
                                        <span class="badge badge-neutral" style="margin-bottom:3px;">{{ $slotOptions[$sName] ?? $sName }}</span>
                                    @endforeach
                                    @if(in_array('shortcode', $aMeta['slots'], true))
                                        <div style="font-size:12px;margin-top:2px;"><code>[addon:{{ $aSlug }}]</code></div>
                                    @endif
                                </td>
                                <td>
                                    @if(!$aMeta['is_valid'])
                                        <span class="badge badge-danger">{{ __('cms.studio.invalid_badge') }}</span>
                                    @elseif($aMeta['is_enabled'])
                                        <span class="badge badge-success">{{ __('cms.status.active') }}</span>
                                    @else
                                        <span class="badge badge-neutral">{{ __('cms.status.inactive') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <a href="{{ route('admin.addons.settings', $aSlug) }}" class="btn btn-secondary btn-sm">{{ __('cms.studio.configure') }}</a>
                                        <a href="{{ route('admin.addons.editor', $aSlug) }}" class="btn btn-secondary btn-sm">{{ __('cms.studio.open_editor') }}</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>{{-- /Tab 2: AI Add-on Studio --}}

    <script nonce="{{ cms_csp_nonce() }}">
    (function () {
        // 2-Tab Switcher
        var tabBtns = document.querySelectorAll('[data-ai-tab-btn]');
        var tabPanels = document.querySelectorAll('[data-ai-tab-panel]');
        var returnTabInput = document.getElementById('ai-provider-return-tab');
        tabBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = btn.getAttribute('data-ai-tab-btn');
                tabBtns.forEach(function (b) {
                    var active = b.getAttribute('data-ai-tab-btn') === target;
                    b.classList.toggle('btn-primary', active);
                    b.classList.toggle('btn-secondary', !active);
                    b.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                tabPanels.forEach(function (p) {
                    p.hidden = p.getAttribute('data-ai-tab-panel') !== target;
                });
                if (returnTabInput) {
                    returnTabInput.value = target;
                }
                try {
                    var url = new URL(window.location.href);
                    url.searchParams.set('tab', target);
                    window.history.replaceState({}, '', url.toString());
                } catch (_) {}
            });
        });

        // Auto-sync Model Name when switching AI Provider
        var providerSelect = document.getElementById('ai_provider');
        var modelInput = document.getElementById('ai_model');
        if (providerSelect && modelInput) {
            providerSelect.addEventListener('change', function () {
                var selected = providerSelect.options[providerSelect.selectedIndex];
                var defModel = selected ? selected.getAttribute('data-default-model') : '';
                if (defModel) {
                    modelInput.value = defModel;
                }
            });
        }

        // Ask the provider which models it offers today
        var modelsBtn = document.getElementById('ai-models-btn');
        var modelsList = document.getElementById('ai-models-list');
        var modelsStatus = document.getElementById('ai-models-status');
        if (modelsBtn && modelsList && providerSelect && modelInput) {
            var request = 0;
            var resetModels = function () {
                request++;
                modelsList.hidden = true;
                modelsStatus.textContent = '';
                modelsBtn.disabled = false;
            };
            providerSelect.addEventListener('change', resetModels);
            modelsBtn.addEventListener('click', async function () {
                resetModels();
                var mine = request;
                modelsBtn.disabled = true;
                modelsStatus.textContent = @json(__('cms.ai.models_loading'));
                var message = '';
                try {
                    var body = new FormData();
                    ['ai_provider', 'ai_api_key', 'ai_base_url'].forEach(function (id) {
                        body.append(id, document.getElementById(id).value);
                    });
                    var res = await fetch(modelsBtn.dataset.url, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': modelsBtn.form.querySelector('[name=_token]').value },
                        body: body
                    });
                    var data = await res.json();
                    if (mine !== request) return;
                    if (!res.ok) {
                        message = data.message || @json(__('cms.ai.models_failed'));
                    } else if (!data.models.length) {
                        message = @json(__('cms.ai.models_none'));
                    } else {
                        var recommended = providerSelect.options[providerSelect.selectedIndex].getAttribute('data-default-model');
                        modelsList.replaceChildren(new Option(@json(__('cms.ai.models_choose')), ''));
                        data.models.forEach(function (id) {
                            modelsList.add(new Option(id === recommended ? id + ' ' + @json(__('cms.ai.models_recommended')) : id, id));
                        });
                        modelsList.value = data.models.indexOf(modelInput.value) === -1 ? '' : modelInput.value;
                        modelsList.hidden = false;
                        if (modelsList.value === '') {
                            message = @json(__('cms.ai.models_current_missing')).replace(':model', function () { return modelInput.value; });
                        }
                    }
                } catch (_) {
                    if (mine !== request) return;
                    message = @json(__('cms.ai.models_failed'));
                }
                modelsStatus.textContent = message;
                modelsBtn.disabled = false;
            });
            modelsList.addEventListener('change', function () {
                if (modelsList.value === '') return;
                modelInput.value = modelsList.value;
                modelInput.dispatchEvent(new Event('input', { bubbles: true }));
                modelsStatus.textContent = @json(__('cms.ai.models_picked'));
            });
        }

        // Copy-Paste Add-on Prompt Builder
        var aSlug = document.getElementById('cp-addon-slug');
        var aAuthor = document.getElementById('cp-addon-author');
        var aSlot = document.getElementById('cp-addon-slot');
        var aIdea = document.getElementById('cp-addon-idea');
        var aPrompt = document.getElementById('ai-addon-copy-prompt');
        var aCopyBtn = document.getElementById('ai-addon-copy-btn');
        var aFeedback = document.getElementById('ai-addon-copy-feedback');
        if (!aSlug || !aPrompt) return;

        var baseTemplate = aPrompt.value;
        var defSlug = 'ai-custom-addon';
        var defAuthor = aAuthor ? (aAuthor.value || 'Custom Studio') : 'Custom Studio';
        var defIdea = 'Build a clean Business Operating Hours & Location card with a subtle open-hours badge and WhatsApp quick link.';
        var defSlot = 'shortcode';

        function rebuildAddonPrompt() {
            var s = (aSlug.value || '').toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/^-+|-+$/g, '') || defSlug;
            var au = (aAuthor && aAuthor.value ? aAuthor.value : '').replace(/[\r\n"]+/g, ' ').trim() || 'Custom Studio';
            var sl = (aSlot && aSlot.value) || defSlot;
            var id = (aIdea && aIdea.value ? aIdea.value : '').trim() || defIdea;
            aPrompt.value = baseTemplate
                .split(defSlug).join(s)
                .split(defAuthor).join(au)
                .split('"' + defSlot + '"').join('"' + sl + '"')
                .split('Placement slot: ' + defSlot).join('Placement slot: ' + sl)
                .replace(defIdea, id);
        }

        aSlug.addEventListener('input', rebuildAddonPrompt);
        if (aAuthor) aAuthor.addEventListener('input', rebuildAddonPrompt);
        if (aSlot) aSlot.addEventListener('change', rebuildAddonPrompt);
        if (aIdea) aIdea.addEventListener('input', rebuildAddonPrompt);

        if (aCopyBtn) {
            aCopyBtn.addEventListener('click', function () {
                var done = function () {
                    if (aFeedback) {
                        aFeedback.style.display = 'inline';
                        setTimeout(function () { aFeedback.style.display = 'none'; }, 2200);
                    }
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(aPrompt.value).then(done).catch(function () {
                        aPrompt.select();
                        document.execCommand('copy');
                        done();
                    });
                } else {
                    aPrompt.select();
                    document.execCommand('copy');
                    done();
                }
            });
        }
    })();
    </script>

    {{-- Live AI Generation & Security-Scan Loading Overlay --}}
    <div id="ai-loading-overlay" class="ai-loading-overlay" role="status" aria-live="polite" hidden>
        <div class="ai-loading-modal">
            <div class="ai-loading-spinner-wrap" aria-hidden="true">
                <span class="ai-loading-ring"></span>
                <span class="ai-loading-core">{!! cms_icon('sparkles', 24) !!}</span>
            </div>
            <h3 id="ai-loading-title" class="ai-loading-title">{{ __('cms.ai.loading_theme_title') }}</h3>
            <p id="ai-loading-step" class="ai-loading-step">{{ __('cms.ai.loading_step_1') }}</p>
            <div class="ai-loading-bar" aria-hidden="true">
                <div class="ai-loading-bar-fill"></div>
            </div>
            <div class="ai-loading-meta">
                <span>{{ __('cms.ai.loading_elapsed') }}:</span>
                <span id="ai-loading-timer" class="ai-loading-timer">0:00</span>
            </div>
            <p class="ai-loading-note">{{ __('cms.ai.loading_wait_note') }}</p>
        </div>
    </div>

    <script nonce="{{ cms_csp_nonce() }}">
    (function () {
        var overlay = document.getElementById('ai-loading-overlay');
        var titleEl = document.getElementById('ai-loading-title');
        var stepEl = document.getElementById('ai-loading-step');
        var timerEl = document.getElementById('ai-loading-timer');
        if (!overlay || !titleEl || !stepEl || !timerEl) return;

        var titles = {
            theme: @json(__('cms.ai.loading_theme_title')),
            addon: @json(__('cms.ai.loading_addon_title')),
            import: @json(__('cms.ai.loading_import_title'))
        };
        var steps = [
            @json(__('cms.ai.loading_step_1')),
            @json(__('cms.ai.loading_step_2')),
            @json(__('cms.ai.loading_step_3')),
            @json(__('cms.ai.loading_step_4'))
        ];
        var workingLabel = @json(__('cms.ai.loading_btn_working'));

        var tickInterval = null;
        var activeBtn = null;
        var activeBtnOriginalHtml = '';

        function formatElapsed(seconds) {
            var mins = Math.floor(seconds / 60);
            var secs = seconds % 60;
            return mins + ':' + (secs < 10 ? '0' : '') + secs;
        }

        function resetOverlay() {
            if (tickInterval) {
                clearInterval(tickInterval);
                tickInterval = null;
            }
            overlay.hidden = true;
            if (activeBtn) {
                activeBtn.disabled = false;
                if (activeBtnOriginalHtml) {
                    activeBtn.innerHTML = activeBtnOriginalHtml;
                }
                activeBtn = null;
                activeBtnOriginalHtml = '';
            }
        }

        document.querySelectorAll('form[data-ai-loading-form]').forEach(function (form) {
            form.addEventListener('submit', function () {
                if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                    return;
                }
                var kind = form.getAttribute('data-ai-loading-form') || 'theme';
                titleEl.textContent = titles[kind] || titles.theme;
                stepEl.textContent = kind === 'import' ? steps[2] : steps[0];
                timerEl.textContent = '0:00';
                overlay.hidden = false;

                var submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn && !submitBtn.disabled) {
                    activeBtn = submitBtn;
                    activeBtnOriginalHtml = submitBtn.innerHTML;
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<span class="ai-btn-spinner" aria-hidden="true"></span>' + workingLabel;
                }

                var startedAt = Date.now();
                if (tickInterval) clearInterval(tickInterval);
                tickInterval = setInterval(function () {
                    var secs = Math.max(0, Math.floor((Date.now() - startedAt) / 1000));
                    timerEl.textContent = formatElapsed(secs);
                    if (kind !== 'import') {
                        if (secs < 4) {
                            stepEl.textContent = steps[0];
                        } else if (secs < 14) {
                            stepEl.textContent = steps[1];
                        } else if (secs < 28) {
                            stepEl.textContent = steps[2];
                        } else {
                            stepEl.textContent = steps[3];
                        }
                    }
                }, 1000);
            });
        });

        // Cleanly reset overlay & button if browser restores page from bfcache (Back button)
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                resetOverlay();
            }
        });
    })();
    </script>
@endsection
