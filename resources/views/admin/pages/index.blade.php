@extends('admin.layouts.app')

@section('title', __('cms.pages.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.pages.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.pages.subtitle') }}</p>
        </div>
        @php($structureLocked = \App\Support\PageBuilder\BuilderPolicy::isStructureLockedFor(auth()->user()))
        @unless($structureLocked)
            <div class="btn-group">
                @include('admin.trash._link', ['type' => 'pages'])
                <a href="{{ route('admin.pages.create') }}" class="btn btn-primary">
                    + {{ __('cms.pages.new_page') }}
                </a>
            </div>
        @endunless
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{!! cms_icon('menu', 16) !!} {{ __('cms.pages.menu_controls_title') }}</h2>
        </div>
        <div class="card-body">
            <p style="margin-top:0;margin-bottom:14px;color:var(--text-muted);font-size:0.93rem;">
                {{ __('cms.pages.menu_controls_desc') }}
            </p>
            @if($structureLocked)
                <p class="form-help" style="margin:0;">{{ __('cms.pages.structure_locked') }}</p>
            @else
            <form method="POST" action="{{ route('admin.pages.menu-settings') }}">
                @csrf
                @method('PUT')
                <div style="display:flex;flex-wrap:wrap;gap:22px;align-items:center;">
                    <label class="form-check">
                        <input type="checkbox" name="menu_show_blog" value="1" {{ $menuShowsBlog ? 'checked' : '' }}>
                        <span>
                            {{ __('cms.pages.menu_show_blog', ['label' => $blogLabel]) }}
                            @if(!$blogModuleEnabled)
                                <small style="color:var(--text-muted);font-weight:500;">({{ __('cms.pages.module_disabled_note') }})</small>
                            @endif
                        </span>
                    </label>

                    <label class="form-check">
                        <input type="checkbox" name="menu_show_whatsapp" value="1" {{ $menuShowsWhatsapp ? 'checked' : '' }}>
                        <span>
                            {{ __('cms.pages.menu_show_whatsapp') }}
                            @if(!$hasWhatsapp)
                                <small style="color:var(--text-muted);font-weight:500;">({{ __('cms.pages.whatsapp_not_set_note') }})</small>
                            @endif
                        </span>
                    </label>

                    <button type="submit" class="btn btn-primary btn-sm">{{ __('cms.pages.menu_controls_save') }}</button>
                </div>
            </form>
            @endif
        </div>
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
                                        @elseif($structureLocked)
                                            <span class="badge">{{ $page->show_in_nav ? __('cms.pages.in_menu').' (#'.$page->nav_order.')' : __('cms.pages.hidden_menu') }}</span>
                                        @else
                                            <form method="POST" action="{{ route('admin.pages.toggle-nav', $page) }}" style="display:inline-flex;align-items:center;gap:6px;">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn {{ $page->show_in_nav ? 'btn-secondary' : 'btn-secondary' }} btn-sm" style="padding:4px 10px;font-size:12.5px;" title="{{ $page->show_in_nav ? __('cms.pages.hide_from_menu') : __('cms.pages.show_in_menu') }}">
                                                    @if($page->show_in_nav)
                                                        <span style="color:#16a34a;">&#9679;</span> {{ __('cms.pages.in_menu') }} (#{{ $page->nav_order }})
                                                    @else
                                                        <span style="color:#94a3b8;">&#9675;</span> {{ __('cms.pages.hidden_menu') }}
                                                    @endif
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                    <td>{{ \App\Support\Cms::localTime($page->updated_at)->format('d M Y, H:i') }}</td>
                                    <td>
                                        <div class="btn-group">
                                            <a href="{{ route('admin.builder.edit', $page) }}" class="btn btn-primary btn-sm">
                                                {!! cms_icon('edit', 13) !!} {{ __('cms.builder.title') }}
                                            </a>
                                            <a href="{{ route('admin.pages.edit', $page) }}" class="btn btn-secondary btn-sm">
                                                {{ __('cms.common.edit') }}
                                            </a>
                                            <a href="{{ $page->publicUrl() }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                                                {{ __('cms.common.view') }}
                                            </a>
                                            @if(!$structureLocked && !$page->isTheHome())
                                                <form method="POST" action="{{ route('admin.pages.destroy', $page) }}" data-confirm="{{ __('cms.trash.confirm_move') }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger-outline btn-sm">
                                                        {{ __('cms.trash.move') }}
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
