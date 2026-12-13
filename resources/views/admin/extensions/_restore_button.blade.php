@php($previous = \App\Support\ExtensionReplacer::backup($kind, $slug))
@if($previous)
    <form method="POST" action="{{ route('admin.extensions.restore', [$kind, $slug]) }}" data-confirm="{{ __('cms.studio.restore_confirm') }}">
        @csrf
        <button type="submit" class="btn btn-secondary btn-sm">{{ ($previous['version'] ?? '') !== '' ? __('cms.studio.restore_version', ['version' => $previous['version']]) : __('cms.studio.restore_button') }}</button>
    </form>
@endif
