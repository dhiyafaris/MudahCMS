@extends('admin.layouts.app')

@section('title', __('cms.offsite.code_title'))

@section('content')
    <div class="page-header">
        <h1 class="page-title">{{ __('cms.offsite.code_title') }}</h1>
    </div>

    <div class="card">
        <div class="card-body">
            <p style="margin-top:0;">{{ __('cms.offsite.code_desc') }}</p>
            <p id="recovery-code" style="font-family:monospace;font-size:1.25rem;font-weight:700;letter-spacing:.04em;overflow-wrap:anywhere;user-select:all;border:2px solid var(--border);border-radius:10px;padding:16px;margin:0 0 12px;">{{ $code }}</p>
            <div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:16px;">
                <button type="button" class="btn btn-secondary btn-sm" data-copy="{{ $code }}" data-copied-label="{{ __('cms.common.copied') }}">{!! cms_icon('copy', 14) !!} {{ __('cms.offsite.copy_code') }}</button>
                <a class="btn btn-secondary btn-sm" download="{{ __('cms.offsite.code_file') }}.txt" href="data:text/plain;charset=utf-8,{{ rawurlencode(__('cms.offsite.code_file_text', ['site' => \App\Support\NotificationService::siteName(), 'code' => $code])) }}">{!! cms_icon('download', 14) !!} {{ __('cms.offsite.download_code') }}</a>
            </div>
            <div class="alert alert-warning">{{ __('cms.offsite.code_warning') }}</div>

            @if($backup && ! $backup->isOnHere())
                <form method="POST" action="{{ route('admin.system.offsite.on', $backup->place->key()) }}">
                    @csrf
                    <label class="form-check" style="margin:0 0 14px;">
                        <input type="checkbox" name="code_saved" value="1" required>
                        <span>{{ __('cms.offsite.tick_saved') }}</span>
                    </label>
                    <button type="submit" class="btn btn-primary">{{ __('cms.offsite.turn_on_send', ['place' => $backup->place->label()]) }}</button>
                    <a href="{{ route('admin.system.index') }}#offsite" class="btn btn-secondary">{{ __('cms.common.cancel') }}</a>
                </form>
            @else
                <a href="{{ route('admin.system.index') }}#offsite" class="btn btn-primary">{{ __('cms.offsite.code_done') }}</a>
            @endif
        </div>
    </div>
@endsection
