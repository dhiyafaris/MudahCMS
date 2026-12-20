@extends('admin.layouts.app')

@section('title', __('cms.studio.addons_title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.studio.addons_title') }}</h1>
            <p class="page-subtitle">{{ __('cms.studio.addons_subtitle') }}</p>
        </div>
    </div>

    @if(auth()->user()->isSuperAdmin())
        @include('admin.extensions._replace_pending', ['kind' => 'addon'])

        <div class="form-grid" style="margin-bottom:24px;">
            <div class="card" style="margin-bottom:0;">
                <div class="card-header">
                    <h2 class="card-title">{{ __('cms.studio.create_addon_heading') }}</h2>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.addons.store') }}">
                        @csrf
                        <div class="form-grid">
                            <div class="form-group">
                                <label class="form-label" for="addon-name">{{ __('cms.studio.addon_name') }}</label>
                                <input id="addon-name" type="text" name="name" value="{{ old('name') }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => 'Promo Card']) }}" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="addon-slug">{{ __('cms.studio.folder_slug') }}</label>
                                <input id="addon-slug" type="text" name="slug" value="{{ old('slug') }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => 'promo-card']) }}" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="addon-slot">{{ __('cms.studio.placement_label') }}</label>
                            <select id="addon-slot" name="slot" class="form-select">
                                @foreach($slotOptions as $slotKey => $slotLabel)
                                    <option value="{{ $slotKey }}" {{ old('slot', 'body_end') === $slotKey ? 'selected' : '' }}>{{ $slotLabel }}</option>
                                @endforeach
                            </select>
                            <span class="form-help">{!! __('cms.studio.addon_slot_help', ['shortcode' => '<code>shortcode</code>', 'tag' => '<code>[addon:slug]</code>', 'slots' => '<code>body_start</code> / <code>body_end</code>']) !!}</span>
                        </div>
                        <button type="submit" class="btn btn-primary">+ {{ __('cms.studio.create_addon_btn') }}</button>
                    </form>
                </div>
            </div>

            <div class="card" style="margin-bottom:0;">
                <div class="card-header">
                    <h2 class="card-title">{{ __('cms.studio.upload_addon_heading') }}</h2>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.addons.upload') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="form-group">
                            <label class="form-label" for="addon_zip">{{ __('cms.studio.addon_zip_label') }}</label>
                            <input id="addon_zip" type="file" name="addon_zip" accept=".zip" class="form-control" required>
                            <span class="form-help">{{ __('cms.studio.upload_addon_help') }}</span>
                        </div>
                        <button type="submit" class="btn btn-secondary">{{ __('cms.studio.install_addon_zip') }}</button>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.studio.installed_addons', ['count' => count($addons)]) }}</h2>
        </div>
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>{{ __('cms.studio.col_addon') }}</th>
                        <th>{{ __('cms.studio.col_slots') }}</th>
                        <th>{{ __('cms.common.status') }}</th>
                        <th>{{ __('cms.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($addons as $slug => $addon)
                        <tr>
                            <td>
                                <strong>{{ $addon['name'] }}</strong>
                                <span style="color:var(--text-muted);font-size:13px;">v{{ $addon['version'] }}</span>
                                <div style="font-size:14px;color:var(--text-muted);margin-top:2px;">{{ $addon['description'] }}</div>
                                @if(! $addon['is_valid'])
                                    <ul style="margin:6px 0 0;padding-left:18px;font-size:13px;color:var(--danger);">
                                        @foreach($addon['errors'] as $err)
                                            <li>{{ $err }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                            <td>
                                @foreach($addon['slots'] as $slot)
                                    <span class="badge badge-neutral" style="margin-bottom:4px;">{{ $slotOptions[$slot] ?? $slot }}</span>
                                @endforeach
                                @if(in_array('shortcode', $addon['slots'], true))
                                    <div style="margin-top:4px;font-size:13px;"><code>[addon:{{ $slug }}]</code></div>
                                @endif
                            </td>
                            <td>
                                @if($addon['is_enabled'])
                                    <span class="badge badge-success">{{ __('cms.status.active') }}</span>
                                @else
                                    <span class="badge badge-neutral">{{ __('cms.status.inactive') }}</span>
                                @endif
                            </td>
                            <td>
                                <div class="btn-group">
                                    <form method="POST" action="{{ route('admin.addons.toggle', $slug) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm {{ $addon['is_enabled'] ? 'btn-secondary' : 'btn-success' }}">
                                            {{ $addon['is_enabled'] ? __('cms.studio.disable') : __('cms.studio.enable') }}
                                        </button>
                                    </form>

                                    @if(!empty($addon['settings_schema']) || auth()->user()->isSuperAdmin())
                                        <a href="{{ route('admin.addons.settings', $slug) }}" class="btn btn-primary btn-sm">
                                            {{ __('cms.studio.configure') }}
                                        </a>
                                    @endif

                                    @if(auth()->user()->isSuperAdmin())
                                        <a href="{{ route('admin.addons.editor', $slug) }}" class="btn btn-secondary btn-sm">
                                            {{ __('cms.studio.code') }}
                                        </a>
                                        @include('admin.extensions._restore_button', ['kind' => 'addon'])
                                        <form method="POST" action="{{ route('admin.addons.destroy', $slug) }}" data-confirm="{{ __('cms.common.confirm_delete') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.common.delete') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
