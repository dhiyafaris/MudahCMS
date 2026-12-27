@extends('admin.layouts.app')

@section('title', $blogLabel)

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ $blogLabel }}</h1>
            <p class="page-subtitle">{{ __('cms.posts.subtitle') }} (<code>/{{ $blogSlug }}</code>)</p>
        </div>
        <div class="btn-group">
            @include('admin.trash._link', ['type' => 'posts'])
            <a href="{{ route('admin.posts.create') }}" class="btn btn-primary">
                + {{ __('cms.posts.new_post') }}
            </a>
        </div>
    </div>

    @if(auth()->user()->isSuperAdmin())
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{!! cms_icon('settings', 16) !!} {{ __('cms.posts.blog_settings_title') }}</h2>
                <span class="badge badge-neutral">Super Admin</span>
            </div>
            <div class="card-body">
                <p style="margin-top:0;margin-bottom:14px;color:var(--text-muted);font-size:0.93rem;">
                    {{ __('cms.posts.blog_settings_desc') }}
                </p>

                <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px;">
                    @foreach([[__('cms.posts.preset_blog'), 'blog'], [__('cms.posts.preset_news'), 'news'], [__('cms.posts.preset_articles'), 'articles'], [__('cms.posts.preset_updates'), 'updates']] as [$pLabel, $pSlug])
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm"
                            data-fill="{{ json_encode(['#blog_label' => $pLabel, '#blog_slug' => $pSlug]) }}"
                        >
                            {{ $pLabel }} (<code>/{{ $pSlug }}</code>)
                        </button>
                    @endforeach
                </div>

                <form method="POST" action="{{ route('admin.posts.blog-settings') }}">
                    @csrf
                    @method('PUT')
                    <div class="form-grid">
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="blog_label">{{ __('cms.posts.blog_label_field') }}</label>
                            <input
                                id="blog_label"
                                type="text"
                                name="blog_label"
                                value="{{ old('blog_label', $blogLabel) }}"
                                class="form-control"
                                placeholder="Blog"
                                maxlength="50"
                                required
                            >
                            <span class="form-help">{{ __('cms.posts.blog_label_help') }}</span>
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="blog_slug">{{ __('cms.posts.blog_slug_field') }}</label>
                            <input
                                id="blog_slug"
                                type="text"
                                name="blog_slug"
                                value="{{ old('blog_slug', $blogSlug) }}"
                                class="form-control"
                                placeholder="blog"
                                maxlength="40"
                                required
                            >
                            <span class="form-help">{{ __('cms.posts.blog_slug_help', ['url' => url('/'.$blogSlug)]) }}</span>
                        </div>
                    </div>
                    <div style="margin-top:16px;">
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('cms.posts.blog_settings_save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.posts.index') }}" class="filter-bar">
                <input
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    class="form-control"
                    placeholder="{{ __('cms.posts.search_placeholder') }}"
                >
                <select name="status" class="form-select">
                    <option value="">{{ __('cms.common.all') }}</option>
                    <option value="published" {{ $status === 'published' ? 'selected' : '' }}>{{ __('cms.status.published') }}</option>
                    <option value="draft" {{ $status === 'draft' ? 'selected' : '' }}>{{ __('cms.status.draft') }}</option>
                </select>
                <button type="submit" class="btn btn-secondary">{{ __('cms.common.filter') }}</button>
            </form>

            @if($posts->isEmpty())
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.common.no_results') }}</p>
            @else
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>{{ __('cms.posts.field_title') }}</th>
                                <th>{{ __('cms.common.status') }}</th>
                                <th>{{ __('cms.common.updated_at') }}</th>
                                <th>{{ __('cms.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($posts as $post)
                                <tr>
                                    <td>
                                        <strong>{{ $post->title }}</strong>
                                        <div style="font-size:13px;color:var(--text-muted);">/{{ $blogSlug }}/{{ $post->slug }}</div>
                                    </td>
                                    <td>
                                        @if($post->isPublished() && $post->published_at && $post->published_at->isFuture())
                                            <span class="badge badge-primary" title="{{ \App\Support\Cms::localTime($post->published_at)->format('d M Y, H:i') }}">
                                                {{ __('cms.posts.scheduled') }}
                                            </span>
                                        @else
                                            <span class="badge {{ $post->isPublished() ? 'badge-success' : 'badge-warning' }}">
                                                {{ __('cms.status.'.$post->status) }}
                                            </span>
                                        @endif
                                    </td>
                                    <td>{{ \App\Support\Cms::localTime($post->updated_at)->format('d M Y, H:i') }}</td>
                                    <td>
                                        <div class="btn-group">
                                            <a href="{{ route('admin.posts.edit', $post) }}" class="btn btn-secondary btn-sm">
                                                {{ __('cms.common.edit') }}
                                            </a>
                                            <form method="POST" action="{{ route('admin.posts.toggle-status', $post) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn btn-secondary btn-sm">
                                                    {{ $post->isPublished() ? __('cms.posts.move_to_draft') : __('cms.posts.publish_now') }}
                                                </button>
                                            </form>
                                            <a href="{{ $post->publicUrl() }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                                                {{ __('cms.common.view') }}
                                            </a>
                                            <form method="POST" action="{{ route('admin.posts.destroy', $post) }}" data-confirm="{{ __('cms.trash.confirm_move') }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-danger-outline btn-sm">
                                                    {{ __('cms.trash.move') }}
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $posts->links() }}
            @endif
        </div>
    </div>
@endsection
