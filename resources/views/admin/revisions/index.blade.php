@extends('admin.layouts.app')

@section('title', __('cms.revisions.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.revisions.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.revisions.subtitle') }}</p>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.revisions.index') }}" class="filter-bar">
                <select name="type" class="form-select">
                    <option value="">{{ __('cms.common.all') }}</option>
                    @if($hasBlockRevisions)
                        <option value="block" {{ $selectedType === 'block' ? 'selected' : '' }}>{{ __('cms.revisions.filter_block') }}</option>
                    @endif
                    <option value="post" {{ $selectedType === 'post' ? 'selected' : '' }}>{{ __('cms.revisions.filter_post') }}</option>
                    <option value="page" {{ $selectedType === 'page' ? 'selected' : '' }}>{{ __('cms.revisions.filter_page') }}</option>
                    <option value="theme_tokens" {{ $selectedType === 'theme_tokens' ? 'selected' : '' }}>{{ __('cms.revisions.filter_theme_tokens') }}</option>
                    @if(auth()->user()->isSuperAdmin())
                        <option value="theme_file" {{ $selectedType === 'theme_file' ? 'selected' : '' }}>{{ __('cms.revisions.filter_theme_file') }}</option>
                        <option value="addon_file" {{ $selectedType === 'addon_file' ? 'selected' : '' }}>{{ __('cms.revisions.filter_addon_file') }}</option>
                    @endif
                </select>
                <button type="submit" class="btn btn-secondary">{{ __('cms.common.filter') }}</button>
            </form>

            @if($revisions->isEmpty())
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.revisions.empty') }}</p>
            @else
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>{{ __('cms.revisions.col_item') }}</th>
                                <th>{{ __('cms.revisions.col_type') }}</th>
                                <th>{{ __('cms.revisions.col_saved_by') }}</th>
                                <th>{{ __('cms.revisions.col_saved_at') }}</th>
                                <th>{{ __('cms.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($revisions as $rev)
                                <tr>
                                    <td>
                                        <strong>{{ $rev->label }}</strong>
                                        <div style="font-size:13px;color:var(--text-muted);"><code>{{ $rev->resource_key }}</code></div>
                                    </td>
                                    <td><span class="badge badge-neutral">{{ \Illuminate\Support\Facades\Lang::has('cms.revisions.type_'.$rev->resource_type) ? __('cms.revisions.type_'.$rev->resource_type) : $rev->resource_type }}</span></td>
                                    <td>{{ $rev->user?->name ?? __('cms.revisions.system_user') }}</td>
                                    <td>{{ \App\Support\Cms::localTime($rev->created_at)->format('d M Y, H:i:s') }}</td>
                                    <td>
                                        <form method="POST" action="{{ route('admin.revisions.restore', $rev) }}" data-confirm="{{ __('cms.revisions.confirm_restore') }}">
                                            @csrf
                                            <button type="submit" class="btn btn-primary btn-sm">
                                                &#8634; {{ __('cms.revisions.restore_btn') }}
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $revisions->links() }}
            @endif
        </div>
    </div>
@endsection
