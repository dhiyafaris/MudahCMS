@extends('admin.layouts.app')

@section('title', __('cms.pages.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.pages.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.pages.subtitle') }}</p>
        </div>
        <a href="{{ route('admin.pages.create') }}" class="btn btn-primary">
            + {{ __('cms.pages.new_page') }}
        </a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.pages.index') }}" class="filter-bar">
                <input
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    class="form-control"
                    placeholder="{{ __('cms.pages.search_placeholder') }}"
                >
                <select name="status" class="form-select">
                    <option value="">{{ __('cms.common.all') }}</option>
                    <option value="published" {{ $status === 'published' ? 'selected' : '' }}>{{ __('cms.status.published') }}</option>
                    <option value="draft" {{ $status === 'draft' ? 'selected' : '' }}>{{ __('cms.status.draft') }}</option>
                </select>
                <button type="submit" class="btn btn-secondary">{{ __('cms.common.filter') }}</button>
            </form>

            @if($pages->isEmpty())
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.common.no_results') }}</p>
            @else
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>{{ __('cms.pages.field_title') }}</th>
                                <th>{{ __('cms.common.status') }}</th>
                                <th>{{ __('cms.front.menu') }}</th>
                                <th>{{ __('cms.common.updated_at') }}</th>
                                <th>{{ __('cms.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($pages as $page)
                                <tr>
                                    <td>
                                        <strong>@if($page->is_home){!! cms_icon('home', 14) !!} @endif{{ $page->title }}</strong>
                                        <div style="font-size:13px;color:var(--text-muted);">{{ $page->is_home ? '/' : '/'.$page->slug }}</div>
                                    </td>
                                    <td>
                                        <span class="badge {{ $page->isPublished() ? 'badge-success' : 'badge-warning' }}">
                                            {{ __('cms.status.'.$page->status) }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($page->is_home)
                                            <span class="badge badge-primary">{{ __('cms.front.home') }}</span>
                                        @elseif($page->show_in_nav)
                                            <span class="badge badge-primary">{{ __('cms.pages.in_menu') }} (#{{ $page->nav_order }})</span>
                                        @else
                                            <span class="badge badge-neutral">{{ __('cms.pages.hidden_menu') }}</span>
                                        @endif
                                    </td>
                                    <td>{{ $page->updated_at->format('d M Y, H:i') }}</td>
                                    <td>
                                        <div class="btn-group">
                                            <a href="{{ route('admin.builder.edit', $page) }}" class="btn btn-primary btn-sm">
                                                &#9998; {{ __('cms.builder.title') }}
                                            </a>
                                            <a href="{{ route('admin.pages.edit', $page) }}" class="btn btn-secondary btn-sm">
                                                {{ __('cms.common.edit') }}
                                            </a>
                                            <a href="{{ $page->publicUrl() }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                                                {{ __('cms.common.view') }}
                                            </a>
                                            @if(!$page->is_home)
                                                <form method="POST" action="{{ route('admin.pages.destroy', $page) }}" onsubmit="return confirm('{{ __('cms.common.confirm_delete') }}');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger-outline btn-sm">
                                                        {{ __('cms.common.delete') }}
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $pages->links() }}
            @endif
        </div>
    </div>
@endsection
