@extends('admin.layouts.app')

@section('title', __('cms.offsite.connect_link', ['place' => 'Dropbox']))

@section('content')
    <div class="page-header">
        <h1 class="page-title">{{ __('cms.offsite.connect_link', ['place' => 'Dropbox']) }}</h1>
    </div>

    <div class="card">
        <div class="card-body">
            <p style="margin-top:0;">{{ __('cms.offsite.dropbox_intro') }}</p>
            <form method="POST" action="{{ route('admin.system.dropbox.connect.save') }}">
                @csrf
                <ol style="margin:0 0 18px;padding-left:22px;display:grid;gap:14px;">
                    <li>
                        <p style="margin:0 0 8px;">{{ __('cms.offsite.dropbox_step1') }}</p>
                        <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">{{ __('cms.offsite.dropbox_open') }}</a>
                    </li>
                    <li>
                        <label class="form-label" for="code">{{ __('cms.offsite.dropbox_step2') }}</label>
                        <input id="code" type="text" name="code" class="form-control" style="max-width:520px;" autocomplete="off" spellcheck="false" maxlength="300" required>
                    </li>
                </ol>
                <button type="submit" class="btn btn-primary">{{ __('cms.offsite.connect_link', ['place' => 'Dropbox']) }}</button>
                <a href="{{ route('admin.system.index') }}#offsite" class="btn btn-secondary">{{ __('cms.common.cancel') }}</a>
            </form>
        </div>
    </div>
@endsection
