@extends('admin.layouts.app')

@section('title', $theme['name'].' — '.__($readOnly ? 'cms.studio.view_files' : 'cms.studio.open_editor'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ $theme['name'] }} (<code>themes/{{ $theme['slug'] }}</code>)</h1>
            <p class="page-subtitle">{{ __('cms.studio.theme_editor_subtitle') }}</p>
        </div>
        <div class="btn-group">
            <a href="{{ route('admin.themes.index') }}" class="btn btn-secondary">&larr; {{ __('cms.common.back') }}</a>
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-secondary">{{ __('cms.nav.view_website') }} &#8599;</a>
        </div>
    </div>

    <div class="form-layout-sidebar">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">@unless($readOnly){{ __('cms.studio.editing') }} @endunless<code>{{ $selectedFile }}</code></h2>
                <span class="badge badge-success">{{ __('cms.studio.safe_badge') }}</span>
            </div>
            <div class="card-body">
                @if($templateWarnings)
                    <div class="alert alert-warning" role="status">
                        {{ __('cms.studio.check_intro') }}
                        <ul>
                            @foreach($templateWarnings as $warning)
                                <li>{{ $warning }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if($readOnly)
                    <div class="alert alert-info" role="status">
                        {{ __('cms.studio.built_in_read_only') }}
                        <a href="{{ route('admin.themes.index', ['duplicate' => $theme['slug']]) }}#duplicate" class="btn btn-primary btn-sm" style="margin-left:8px;">{{ __('cms.studio.duplicate_to_edit') }}</a>
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.themes.editor.save', $theme['slug']) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="file" value="{{ $selectedFile }}">

                    <div class="form-group">
                        <textarea
                            name="content"
                            class="form-textarea"
                            rows="22"
                            @if($readOnly) readonly @endif
                            spellcheck="false"
                            style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 14px; line-height: 1.55; min-height: 460px;"
                        >{{ old('content', $content) }}</textarea>
                    </div>

                    @unless($readOnly)
                        <button type="submit" class="btn btn-primary">{{ __('cms.studio.validate_save') }}</button>
                    @endunless
                </form>
            </div>
        </div>

        <div>
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">{{ __('cms.studio.theme_files') }}</h2>
                </div>
                <div class="card-body" style="padding:12px;">
                    <div style="display:grid;gap:6px;">
                        @foreach($files as $file)
                            <a href="{{ route('admin.themes.editor', ['slug' => $theme['slug'], 'file' => $file]) }}"
                               class="btn btn-sm {{ $file === $selectedFile ? 'btn-primary' : 'btn-secondary' }}"
                               style="justify-content:flex-start;font-family:monospace;">
                                {{ $file }}
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">{{ __('cms.studio.cheat_sheet') }}</h2>
                </div>
                <div class="card-body" style="font-size:13px;display:grid;gap:8px;">
                    <div><code>@{{ site.title }}</code> — {{ __('cms.studio.tag_site_title') }}</div>
                    <div><code>@{{ cms.text('key', 'Default') }}</code> — {{ __('cms.studio.tag_inline_text') }}</div>
                    <div><code>@{{{ cms.richtext('key', '&lt;p&gt;...&lt;/p&gt;') }}}</code> — {{ __('cms.studio.tag_rich_text') }}</div>
                    <div><code>@{{{ cms.attr('key', 'text', 'Label') }}}</code> — {{ __('cms.studio.tag_edit_hook') }}</div>
                    <div><code>@{{ cms.image('key', 'images/hero.svg') }}</code> — {{ __('cms.studio.tag_image') }}</div>
                    <div><code>@{{{ addon('contact-form') }}}</code> — {{ __('cms.studio.tag_addon') }}</div>
                    <div><code>@{{#each latest_posts}} ... @{{/each}}</code> — {{ __('cms.studio.tag_loop_posts') }}</div>
                </div>
            </div>

            @if($revisions->isNotEmpty() && ! $readOnly)
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">{{ __('cms.studio.file_snapshots') }}</h2>
                    </div>
                    <div class="card-body" style="padding:14px;display:grid;gap:10px;">
                        @foreach($revisions as $rev)
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:13px;">
                                <span>{{ \App\Support\Cms::localTime($rev->created_at)->format('d M, H:i') }}</span>
                                <form method="POST" action="{{ route('admin.revisions.restore', $rev) }}" data-confirm="{{ __('cms.revisions.confirm_restore') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-secondary btn-sm">{{ __('cms.studio.restore') }}</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
