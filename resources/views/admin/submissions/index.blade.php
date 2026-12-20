@extends('admin.layouts.app')

@section('title', __('cms.forms.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.forms.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.forms.subtitle') }}</p>
        </div>
        <div class="btn-group" style="align-items:center;">
            <span class="badge {{ $unreadCount > 0 ? 'badge-primary' : 'badge-neutral' }}" style="font-size:15px;padding:8px 14px;">
                {{ $unreadCount }} {{ __('cms.forms.unread') }}
            </span>
            <a href="{{ route('admin.submissions.export', array_filter(['addon' => $addonFilter])) }}" class="btn btn-secondary">{!! cms_icon('download', 15) !!} {{ __('cms.common.export_csv') }}</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            @if(!empty($addonSlugs))
                <form method="GET" action="{{ route('admin.submissions.index') }}" class="filter-bar">
                    <select name="addon" class="form-select">
                        <option value="">{{ __('cms.common.all') }}</option>
                        @foreach($addonSlugs as $slug)
                            <option value="{{ $slug }}" {{ $addonFilter === $slug ? 'selected' : '' }}>{{ $slug }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-secondary">{{ __('cms.common.filter') }}</button>
                </form>
            @endif

            @if($submissions->isEmpty())
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.forms.empty') }}</p>
            @else
                <div style="display:grid;gap:16px;">
                    @foreach($submissions as $item)
                        <div class="card" style="margin-bottom:0;border-left:4px solid {{ $item->is_read ? '#cbd5e1' : '#1d4ed8' }};">
                            <div class="card-header">
                                <div>
                                    <strong>{{ $item->form_title ?: $item->addon_slug }}</strong>
                                    <span class="badge {{ $item->is_read ? 'badge-neutral' : 'badge-primary' }}" style="margin-left:8px;">
                                        {{ $item->is_read ? __('cms.forms.read') : __('cms.forms.unread') }}
                                    </span>
                                    <div style="font-size:13px;color:var(--text-muted);margin-top:2px;">
                                        {{ \App\Support\Cms::localTime($item->created_at)->format('d M Y, H:i') }}
                                        @if($item->page_url)
                                            &middot; {{ $item->page_url }}
                                        @endif
                                    </div>
                                </div>
                                <div class="btn-group">
                                    <form method="POST" action="{{ route('admin.submissions.toggle-read', $item) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-secondary btn-sm">
                                            {{ $item->is_read ? __('cms.forms.mark_unread') : __('cms.forms.mark_read') }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.submissions.destroy', $item) }}" data-confirm="{{ __('cms.common.confirm_delete') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.common.delete') }}</button>
                                    </form>
                                </div>
                            </div>
                            <div class="card-body">
                                <dl style="margin:0;display:grid;gap:10px;">
                                    @foreach(($item->data ?? []) as $label => $value)
                                        <div>
                                            <dt style="font-size:13px;font-weight:700;color:var(--text-muted);text-transform:uppercase;">{{ $label }}</dt>
                                            <dd style="margin:2px 0 0;white-space:pre-line;">{{ $value ?: '—' }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{ $submissions->links() }}
            @endif
        </div>
    </div>
@endsection
