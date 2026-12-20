@extends('admin.layouts.app')

@section('title', $theme['name'].' — '.__('cms.studio.open_editor'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ $theme['name'] }} (<code>themes/{{ $theme['slug'] }}</code>)</h1>
            <p class="page-subtitle">Safe Zero-PHP Template &amp; CSS Editor — every save is automatically scanned for syntax &amp; security and snapshotted for 1-click rollback.</p>
        </div>
        <div class="btn-group">
            <a href="{{ route('admin.themes.index') }}" class="btn btn-secondary">&larr; {{ __('cms.common.back') }}</a>
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-secondary">{{ __('cms.nav.view_website') }} &#8599;</a>
        </div>
    </div>

    <div class="form-layout-sidebar">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Editing: <code>{{ $selectedFile }}</code></h2>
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

                <form method="POST" action="{{ route('admin.themes.editor.save', $theme['slug']) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="file" value="{{ $selectedFile }}">

                    <div class="form-group">
                        <textarea
                            name="content"
                            class="form-textarea"
                            rows="22"
                            spellcheck="false"
                            style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 14px; line-height: 1.55; min-height: 460px;"
                        >{{ old('content', $content) }}</textarea>
                    </div>

                    <button type="submit" class="btn btn-primary">Validate &amp; {{ __('cms.common.save') }}</button>
                </form>
            </div>
        </div>

        <div>
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Theme Files</h2>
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
                    <h2 class="card-title">Safe Tag Cheat Sheet</h2>
                </div>
                <div class="card-body" style="font-size:13px;display:grid;gap:8px;">
                    <div><code>@{{ site.title }}</code> — Website title</div>
                    <div><code>@{{ cms.text('key', 'Default') }}</code> — Inline text</div>
                    <div><code>@{{{ cms.richtext('key', '&lt;p&gt;...&lt;/p&gt;') }}}</code> — Rich text</div>
                    <div><code>@{{{ cms.attr('key', 'text', 'Label') }}}</code> — Click-to-edit hook</div>
                    <div><code>@{{ cms.image('key', 'images/hero.svg') }}</code> — Swappable image</div>
                    <div><code>@{{{ addon('contact-form') }}}</code> — Embed Add-on</div>
                    <div><code>@{{#each latest_posts}} ... @{{/each}}</code> — Loop posts</div>
                </div>
            </div>

            @if($revisions->isNotEmpty())
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">File Snapshots</h2>
                    </div>
                    <div class="card-body" style="padding:14px;display:grid;gap:10px;">
                        @foreach($revisions as $rev)
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:13px;">
                                <span>{{ $rev->created_at->format('d M, H:i') }}</span>
                                <form method="POST" action="{{ route('admin.revisions.restore', $rev) }}" data-confirm="{{ __('cms.revisions.confirm_restore') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-secondary btn-sm">Restore</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
