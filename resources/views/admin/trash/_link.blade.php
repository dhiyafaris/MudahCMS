{{-- Button to the Trash of a list, with how many items are in it. --}}
@php($trashModel = \App\Support\Trash::TYPES[$type])
@if($trashModel::trashReady())
    @php($trashCount = $trashModel::inTrash()->count())
    <a href="{{ route('admin.'.$type.'.trash') }}" class="btn btn-secondary">
        {!! cms_icon('trash', 15) !!} {{ __('cms.trash.title') }}@if($trashCount > 0) ({{ $trashCount }})@endif
    </a>
@endif
