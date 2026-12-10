@extends('admin.layouts.app')

@section('title', __('cms.ai.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{!! cms_icon('sparkles', 22) !!} {{ __('cms.ai.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.ai.subtitle') }}</p>
        </div>
        <div class="btn-group">
            <a href="{{ route('admin.themes.index') }}" class="btn btn-secondary">{{ __('cms.nav.themes') }}</a>
            <a href="{{ route('admin.revisions.index') }}" class="btn btn-secondary">{{ __('cms.nav.revisions') }}</a>
        </div>
    </div>

    @if(session('ai_preview_slug'))
        @php
            $previewSlug = (string) session('ai_preview_slug');
        @endphp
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
                    <form method="POST" action="{{ route('admin.themes.activate', $previewSlug) }}">
                        @csrf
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
                    <button type="button" class="btn btn-primary btn-sm" onclick="navigator.clipboard.writeText(document.getElementById('ai-new-token-value').value)">Copy Token</button>
                </div>

                <label class="form-label">MCP Client Config (Claude Desktop / Cursor / Windsurf / Antigravity)</label>
                <textarea id="ai-mcp-config" readonly class="form-textarea" rows="10" style="font-family:monospace;font-size:0.84rem;">{{ $mcpConfigJson }}</textarea>
                <button type="button" class="btn btn-secondary btn-sm" style="margin-top:8px;" onclick="navigator.clipboard.writeText(document.getElementById('ai-mcp-config').value)">Copy MCP JSON</button>
            </div>
        </div>
    @endif

    {{-- Section 1: BYOK AI Theme Designer & Iterative Refiner --}}
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">1. {{ __('cms.ai.byok_heading') }}</h2>
            <span class="badge {{ $aiConfig['has_key'] ? 'badge-success' : 'badge-warning' }}">
                {{ $aiConfig['has_key'] ? __('cms.ai.key_configured', ['provider' => $providers[$aiConfig['provider']]['label'] ?? $aiConfig['provider']]) : __('cms.ai.key_missing') }}
            </span>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.ai-themes.generate') }}">
                @csrf
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="slug">{{ __('cms.ai.field_slug') }}</label>
                        <input id="slug" type="text" name="slug" value="{{ old('slug', 'ai-custom-theme') }}" class="form-control" placeholder="e.g. kopi-minimal" required>
                        <span class="form-help">{{ __('cms.ai.field_slug_help') }}</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="author">{{ __('cms.ai.field_author') }}</label>
                        <input id="author" type="text" name="author" value="{{ old('author', $defaultAuthor) }}" class="form-control" placeholder="e.g. DhiyaFaris Studio">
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
                            @foreach($customThemes as $cSlug => $cTheme)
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
                    <textarea id="ai-prompt-input" name="prompt" class="form-textarea" rows="4" placeholder="e.g. Buatkan tema kedai kopi minimalis warna krim & coklat gelap, bergaya moden, mesra telefon bimbit dengan butang WhatsApp menonjol." required>{{ old('prompt') }}</textarea>
                    <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('ai-prompt-input').value='Minimalist Malaysian artisan coffee shop landing page with warm cream background, deep espresso brown accents, crisp serif headings, and clear WhatsApp CTA.'">Kopi Artisan</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('ai-prompt-input').value='Elegant modern dark-mode tech creator Link-in-Bio page with electric indigo accents, glass-feel link cards, and smooth hover animations.'">Dark Tech Bio</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('ai-prompt-input').value='Clean luxury Malay wedding photography portfolio gallery with soft champagne tint, sharp photo grid, and minimalist serif typography.'">Wedding Gallery</button>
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

    {{-- Section 2: BYOK AI Provider Configuration (Encrypted API Key) --}}
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">2. {{ __('cms.ai.provider_heading') }}</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.ai-themes.provider') }}">
                @csrf
                @method('PUT')
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="ai_provider">{{ __('cms.ai.field_provider') }}</label>
                        <select id="ai_provider" name="ai_provider" class="form-select">
                            @foreach($providers as $pKey => $pDef)
                                <option value="{{ $pKey }}" {{ old('ai_provider', $aiConfig['provider']) === $pKey ? 'selected' : '' }}>
                                    {{ $pDef['label'] }} (default: {{ $pDef['default_model'] }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="ai_model">{{ __('cms.ai.field_model') }}</label>
                        <input id="ai_model" type="text" name="ai_model" value="{{ old('ai_model', $aiConfig['model']) }}" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="ai_api_key">{{ __('cms.ai.field_api_key') }}</label>
                        <input id="ai_api_key" type="password" name="ai_api_key" class="form-control" placeholder="{{ $aiConfig['has_key'] ? '•••••••••••••••• (Saved Encrypted — leave blank to keep)' : 'Paste your API key' }}" autocomplete="off">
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
    </div>

    {{-- Section 3: Free Copy-Paste Mode (No API Key Needed) --}}
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">3. {{ __('cms.ai.copypaste_heading') }}</h2>
            <span class="badge badge-success">Free • Zero API Key</span>
        </div>
        <div class="card-body">
            <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.ai.copypaste_help') }}</p>

            <form method="POST" action="{{ route('admin.ai-themes.import-json') }}">
                @csrf
                <div class="form-grid" style="margin-bottom:10px;">
                    <div class="form-group">
                        <label class="form-label" for="cp-slug">{{ __('cms.ai.field_slug') }}</label>
                        <input id="cp-slug" type="text" name="import_slug" class="form-control" value="{{ old('import_slug', 'ai-custom-theme') }}" placeholder="e.g. bold-gothic">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="cp-author">{{ __('cms.ai.field_author') }}</label>
                        <input id="cp-author" type="text" name="import_author" class="form-control" value="{{ old('import_author', $defaultAuthor) }}" placeholder="e.g. DhiyaFaris Studio">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="cp-idea">{{ __('cms.ai.field_prompt') }}</label>
                    <input id="cp-idea" type="text" class="form-control" value="Design a modern, clean, mobile-friendly Malaysian business theme with warm minimal aesthetics." placeholder="Describe your desired theme style, colors, and mood...">
                </div>

                <div class="form-group">
                    <label class="form-label">{{ __('cms.ai.step_copy_prompt') }}</label>
                    <textarea id="ai-copy-prompt" readonly class="form-textarea" rows="6" style="font-family:monospace;font-size:0.8rem;">{{ $copyPrompt }}</textarea>
                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:8px;">
                        <button type="button" id="ai-copy-prompt-btn" class="btn btn-secondary btn-sm">
                            {!! cms_icon('copy', 14) !!} <span>{{ __('cms.ai.copy_prompt_btn') }}</span>
                        </button>
                        <span id="ai-copy-feedback" style="font-size:0.84rem;font-weight:600;color:#059669;display:none;">Copied!</span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="bundle_json">{{ __('cms.ai.step_paste_json') }}</label>
                    <textarea id="bundle_json" name="bundle_json" class="form-textarea" rows="7" style="font-family:monospace;font-size:0.84rem;" placeholder="Paste the AI code block here (supports === FILE: theme.json === format or valid JSON)" required>{{ old('bundle_json') }}</textarea>
                    <span class="form-help">Tip: Always click the AI's "Copy code" button inside the code box so quotes and HTML tags stay intact.</span>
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

    <script>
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

    {{-- Section 4: External AI Connector (Scoped Bearer Tokens + REST / MCP Endpoints) --}}
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">4. {{ __('cms.ai.external_heading') }}</h2>
            <span class="badge badge-neutral">REST + MCP JSON-RPC 2.0</span>
        </div>
        <div class="card-body">
            <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.ai.external_help') }}</p>

            <div style="background:#f8fafc;border:1px solid var(--border);border-radius:10px;padding:14px;margin-bottom:18px;font-size:0.88rem;">
                <div><strong>MCP Endpoint:</strong> <code>POST {{ $mcpEndpoint }}</code></div>
                <div style="margin-top:4px;"><strong>REST Spec:</strong> <code>GET {{ $apiBaseUrl }}/theme-spec</code></div>
                <div style="margin-top:4px;"><strong>REST Save/Publish:</strong> <code>POST {{ $apiBaseUrl }}/themes</code> &middot; <code>POST {{ $apiBaseUrl }}/themes/{slug}/publish</code></div>
            </div>

            <form method="POST" action="{{ route('admin.ai-themes.tokens.create') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-bottom:18px;">
                @csrf
                <div style="flex:1;min-width:220px;">
                    <label class="form-label" for="token_name">{{ __('cms.ai.token_name_label') }}</label>
                    <input id="token_name" type="text" name="token_name" class="form-control" placeholder="e.g. Claude Desktop / Cursor AI" required>
                </div>
                <label style="display:flex;align-items:center;gap:6px;padding-bottom:10px;cursor:pointer;">
                    <input type="checkbox" name="allow_publish" value="1" checked>
                    <span>{{ __('cms.ai.allow_publish_label') }}</span>
                </label>
                <button type="submit" class="btn btn-primary">{{ __('cms.ai.create_token_btn') }}</button>
            </form>

            @if($tokens->isEmpty())
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.ai.no_tokens') }}</p>
            @else
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Token Prefix</th>
                                <th>Abilities</th>
                                <th>Last Used</th>
                                <th>Status</th>
                                <th>{{ __('cms.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($tokens as $tok)
                                <tr>
                                    <td><strong>{{ $tok->name }}</strong></td>
                                    <td><code>{{ $tok->token_prefix }}</code></td>
                                    <td><code>{{ implode(', ', (array) $tok->abilities) }}</code></td>
                                    <td>{{ $tok->last_used_at ? $tok->last_used_at->diffForHumans() : 'Never' }}</td>
                                    <td>
                                        <span class="badge {{ $tok->revoked_at ? 'badge-danger' : 'badge-success' }}">
                                            {{ $tok->revoked_at ? 'Revoked' : 'Active' }}
                                        </span>
                                    </td>
                                    <td>
                                        @if(!$tok->revoked_at)
                                            <form method="POST" action="{{ route('admin.ai-themes.tokens.revoke', $tok) }}" onsubmit="return confirm('Revoke this AI API token immediately?');">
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
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.ai.preview_list_heading') }}</h2>
        </div>
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Theme</th>
                        <th>Status</th>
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
@endsection
