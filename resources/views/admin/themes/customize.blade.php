@extends('admin.layouts.app')

@section('title', __('cms.studio.design_title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.studio.design_title') }}</h1>
            <p class="page-subtitle">{{ __('cms.studio.design_subtitle') }}</p>
        </div>
        <div class="btn-group">
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-secondary">
                {{ __('cms.nav.view_website') }} &#8599;
            </a>
            <form method="POST" action="{{ route('admin.design.reset') }}" onsubmit="return confirm('Reset colors and typography back to theme defaults?');">
                @csrf
                <button type="submit" class="btn btn-danger-outline">{{ __('cms.studio.reset_tokens_btn') }}</button>
            </form>
        </div>
    </div>

    @if(!empty($theme['presets']))
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.studio.presets_title') }}</h2>
            </div>
            <div class="card-body">
                <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.studio.presets_help') }}</p>
                <div style="display:flex;flex-wrap:wrap;gap:10px;">
                    @foreach($theme['presets'] as $presetKey => $presetDef)
                        @php
                            $swatch = $presetDef['tokens']['accent_color'] ?? '#1d4ed8';
                            $bgSwatch = $presetDef['tokens']['bg_color'] ?? '#ffffff';
                        @endphp
                        <form method="POST" action="{{ route('admin.design.preset') }}">
                            @csrf
                            <input type="hidden" name="preset" value="{{ $presetKey }}">
                            <button type="submit" class="btn btn-secondary" style="display:inline-flex;align-items:center;gap:8px;">
                                <span style="display:inline-flex;width:22px;height:22px;border-radius:999px;overflow:hidden;border:1px solid rgba(15,23,42,0.2);">
                                    <span style="flex:1;background:{{ $swatch }};"></span>
                                    <span style="flex:1;background:{{ $bgSwatch }};"></span>
                                </span>
                                <span>{{ $presetDef['label'] ?? $presetKey }}</span>
                            </button>
                        </form>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ $theme['name'] ?? 'Active Theme' }} (<code>themes/{{ $theme['slug'] ?? 'starter' }}</code>)</h2>
            <span class="badge badge-success">{{ __('cms.studio.safe_badge') }}</span>
        </div>
        <div class="card-body">
            @if(empty($theme['tokens_schema']))
                <p style="margin:0;color:var(--text-muted);">The active theme does not declare customizable design tokens in <code>theme.json</code>.</p>
            @else
                <form method="POST" action="{{ route('admin.design.update') }}">
                    @csrf
                    @method('PUT')

                    <div class="form-grid">
                        @foreach($theme['tokens_schema'] as $key => $def)
                            @php
                                $type = $def['type'] ?? 'text';
                                $val = old('tokens.'.$key, $tokens[$key] ?? ($def['default'] ?? ''));
                            @endphp
                            <div class="form-group">
                                <label class="form-label" for="token-{{ $key }}">{{ $def['label'] ?? $key }}</label>
                                @if($type === 'color')
                                    <div style="display:flex;align-items:center;gap:12px;">
                                        <input
                                            id="token-{{ $key }}"
                                            type="color"
                                            name="tokens[{{ $key }}]"
                                            value="{{ $val }}"
                                            style="width:62px;height:46px;padding:3px;border:1.5px solid var(--border);border-radius:8px;cursor:pointer;background:#fff;"
                                        >
                                        <span class="badge badge-neutral" style="font-family:monospace;">{{ $val }}</span>
                                    </div>
                                @elseif($type === 'select' && !empty($def['options']))
                                    <select id="token-{{ $key }}" name="tokens[{{ $key }}]" class="form-select">
                                        @foreach($def['options'] as $optVal => $optLabel)
                                            <option value="{{ $optVal }}" {{ $val === (string) $optVal ? 'selected' : '' }}>
                                                {{ $optLabel }}
                                            </option>
                                        @endforeach
                                    </select>
                                @else
                                    <input id="token-{{ $key }}" type="text" name="tokens[{{ $key }}]" value="{{ $val }}" class="form-control">
                                @endif
                                @if(!empty($def['css_var']))
                                    <span class="form-help">CSS token: <code>{{ $def['css_var'] }}</code></span>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    <button type="submit" class="btn btn-primary">{{ __('cms.common.save') }}</button>
                </form>
            @endif
        </div>
    </div>

    @if($revisions->isNotEmpty())
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.nav.revisions') }}</h2>
            </div>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Snapshot</th>
                            <th>{{ __('cms.common.created_at') }}</th>
                            <th>{{ __('cms.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($revisions as $rev)
                            <tr>
                                <td><strong>{{ $rev->label }}</strong></td>
                                <td>{{ $rev->created_at->format('d M Y, H:i') }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.revisions.restore', $rev) }}" onsubmit="return confirm('{{ __('cms.revisions.confirm_restore') }}');">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">{{ __('cms.revisions.restore_btn') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
