@extends('admin.layouts.app')

@section('title', $addon['name'].' — '.__('cms.studio.code'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ $addon['name'] }} (<code>addons/{{ $addon['slug'] }}</code>)</h1>
            <p class="page-subtitle">{!! __('cms.studio.addon_editor_subtitle', ['php' => '<code>&lt;?php</code>', 'script' => '<code>&lt;script&gt;</code>']) !!}</p>
        </div>
        <a href="{{ route('admin.addons.index') }}" class="btn btn-secondary">&larr; {{ __('cms.common.back') }}</a>
    </div>

    <div class="form-layout-sidebar">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.studio.editing') }} <code>{{ $selectedFile }}</code></h2>
                <span class="badge badge-success">Zero-PHP &amp; Zero-JS</span>
            </div>
            <div class="card-body">
                @if(in_array($addon['slug'], \App\Support\AddonManager::BUILT_IN, true))
                    <div class="alert alert-warning" role="status">{{ __('cms.studio.built_in_warning') }}</div>
                @endif

                <form method="POST" action="{{ route('admin.addons.editor.save', $addon['slug']) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="file" value="{{ $selectedFile }}">

                    <div class="form-group">
                        <textarea
                            name="content"
                            class="form-textarea"
                            rows="20"
                            spellcheck="false"
                            style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 14px; line-height: 1.55; min-height: 420px;"
                        >{{ old('content', $content) }}</textarea>
                    </div>

                    <button type="submit" class="btn btn-primary">{{ __('cms.studio.validate_save') }}</button>
                </form>
            </div>
        </div>

        <div>
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">{{ __('cms.studio.addon_files') }}</h2>
                </div>
                <div class="card-body" style="padding:12px;display:grid;gap:6px;">
                    @foreach($files as $file)
                        <a href="{{ route('admin.addons.editor', ['slug' => $addon['slug'], 'file' => $file]) }}"
                           class="btn btn-sm {{ $file === $selectedFile ? 'btn-primary' : 'btn-secondary' }}"
                           style="justify-content:flex-start;font-family:monospace;">
                            {{ $file }}
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">{{ __('cms.studio.available_vars') }}</h2>
                </div>
                <div class="card-body" style="font-size:13px;display:grid;gap:8px;">
                    <div><code>@{{ config.field_name }}</code> — {{ __('cms.studio.var_setting') }}</div>
                    <div><code>@{{ site.title }}</code>, <code>@{{ site.whatsapp_url }}</code></div>
                    <div><code>@{{#each lists.items}} ... @{{/each}}</code> — {{ __('cms.studio.var_repeater') }}</div>
                    <div><code>@{{{ form.csrf }}}</code>, <code>@{{{ form.honeypot }}}</code>, <code>@{{{ form.fields_html }}}</code></div>
                </div>
            </div>
        </div>
    </div>
@endsection
