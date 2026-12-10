@extends('admin.layouts.app')

@section('title', __('cms.posts.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.posts.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.posts.subtitle') }}</p>
        </div>
        <a href="{{ route('admin.posts.create') }}" class="btn btn-primary">
            + {{ __('cms.posts.new_post') }}
        </a>
    </div>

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
                                        <div style="font-size:13px;color:var(--text-muted);">/news/{{ $post->slug }}</div>
                                    </td>
                                    <td>
                                        <span class="badge {{ $post->isPublished() ? 'badge-success' : 'badge-warning' }}">
                                            {{ __('cms.status.'.$post->status) }}
                                        </span>
                                    </td>
                                    <td>{{ $post->updated_at->format('d M Y, H:i') }}</td>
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
                                            <form method="POST" action="{{ route('admin.posts.destroy', $post) }}" onsubmit="return confirm('{{ __('cms.common.confirm_delete') }}');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-danger-outline btn-sm">
                                                    {{ __('cms.common.delete') }}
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
