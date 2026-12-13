{{-- An uploaded ZIP with the same name as an installed theme/add-on waits here for confirmation. --}}
@php($pending = \App\Support\ExtensionReplacer::pending($kind))
@if($pending)
    <div class="card" id="replace-pending" style="border:2px solid var(--warning);">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.studio.replace_heading', ['name' => $pending['name']]) }}</h2>
        </div>
        <div class="card-body">
            <p>{{ __('cms.studio.replace_intro', ['name' => $pending['name']]) }}</p>
            <p>
                {{ __('cms.studio.replace_installed') }}: <strong>{{ $pending['installed_version'] !== '' ? 'v'.$pending['installed_version'] : __('cms.studio.replace_no_version') }}</strong>
                &rarr;
                {{ __('cms.studio.replace_new') }}: <strong>{{ $pending['version'] !== '' ? 'v'.$pending['version'] : __('cms.studio.replace_no_version') }}</strong>
            </p>
            @if($pending['comparison'] === 'older')
                <div class="alert alert-danger" role="alert">{{ __('cms.studio.replace_older') }}</div>
            @else
                <p><span class="badge {{ $pending['comparison'] === 'newer' ? 'badge-success' : 'badge-warning' }}">{{ __('cms.studio.replace_'.$pending['comparison']) }}</span></p>
            @endif
            <div class="btn-group">
                <form method="POST" action="{{ route('admin.extensions.replace.confirm', $kind) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">{{ __('cms.studio.replace_confirm') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.extensions.replace.cancel', $kind) }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary">{{ __('cms.studio.replace_cancel') }}</button>
                </form>
            </div>
        </div>
    </div>
@endif
