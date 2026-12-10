@extends('admin.layouts.app')

@section('title', $addon['name'].' — '.__('cms.studio.configure'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ $addon['name'] }}</h1>
            <p class="page-subtitle">{{ $addon['description'] }}</p>
        </div>
        <a href="{{ route('admin.addons.index') }}" class="btn btn-secondary">&larr; {{ __('cms.common.back') }}</a>
    </div>

    <div class="card" style="max-width:780px;">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.studio.configure') }}</h2>
            <span class="badge {{ $addon['is_enabled'] ? 'badge-success' : 'badge-neutral' }}">
                {{ $addon['is_enabled'] ? __('cms.status.active') : __('cms.status.inactive') }}
            </span>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.addons.settings.update', $addon['slug']) }}">
                @csrf
                @method('PUT')

                @foreach($addon['settings_schema'] as $key => $def)
                    @php
                        $type = $def['type'] ?? 'text';
                        $val = old('config.'.$key, $addon['config'][$key] ?? ($def['default'] ?? ''));
                    @endphp
                    <div class="form-group">
                        <label class="form-label" for="cfg-{{ $key }}">{{ $def['label'] ?? $key }}</label>

                        @if($type === 'textarea' || $type === 'repeater')
                            <textarea id="cfg-{{ $key }}" name="config[{{ $key }}]" class="form-textarea" rows="{{ $type === 'repeater' ? 6 : 4 }}">{{ $val }}</textarea>
                        @elseif($type === 'color')
                            <div style="display:flex;align-items:center;gap:12px;">
                                <input id="cfg-{{ $key }}" type="color" name="config[{{ $key }}]" value="{{ $val }}" style="width:62px;height:46px;padding:3px;border:1.5px solid var(--border);border-radius:8px;background:#fff;">
                                <span class="badge badge-neutral" style="font-family:monospace;">{{ $val }}</span>
                            </div>
                        @elseif($type === 'toggle')
                            <label class="form-check">
                                <input type="checkbox" name="config[{{ $key }}]" value="1" {{ !empty($val) ? 'checked' : '' }}>
                                <span>{{ $def['label'] ?? $key }}</span>
                            </label>
                        @else
                            <input id="cfg-{{ $key }}" type="text" name="config[{{ $key }}]" value="{{ $val }}" class="form-control">
                        @endif
                    </div>
                @endforeach

                <button type="submit" class="btn btn-primary">{{ __('cms.common.save') }}</button>
            </form>
        </div>
    </div>
@endsection
