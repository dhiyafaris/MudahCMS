@extends('admin.layouts.app')

@section('title', __('cms.trash.title').': '.$listName)

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.trash.title') }}: {{ $listName }}</h1>
            <p class="page-subtitle">{{ __('cms.trash.subtitle', ['days' => $days]) }}</p>
        </div>
        <a href="{{ route('admin.'.$type.'.index') }}" class="btn btn-secondary">{{ __('cms.trash.back_to', ['list' => $listName]) }}</a>
    </div>

    <div class="card">
        <div class="card-body">
            @if($items->isEmpty())
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.trash.empty') }}</p>
            @else
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>{{ __('cms.trash.col_name') }}</th>
                                <th>{{ __('cms.trash.col_moved') }}</th>
                                <th>{{ __('cms.trash.col_left') }}</th>
                                <th>{{ __('cms.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($items as $item)
                                <tr>
                                    <td>
                                        <strong>{{ $item->title ?? $item->name }}</strong>
                                        @if($type !== 'products')
                                            <div style="font-size:13px;color:var(--text-muted);">/{{ $item->addressBeforeTrash() }}</div>
                                        @endif
                                    </td>
                                    <td>{{ \App\Support\Cms::localTime($item->trashed_at)->format('d M Y, H:i') }}</td>
                                    <td>{{ trans_choice('cms.trash.days_left', $item->trashDaysLeft()) }}</td>
                                    <td>
                                        <div class="btn-group">
                                            <form method="POST" action="{{ route('admin.'.$type.'.trash.put-back', $item->id) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn btn-primary btn-sm">{{ __('cms.trash.put_back') }}</button>
                                            </form>
                                            @if(auth()->user()->isSuperAdmin())
                                                <form method="POST" action="{{ route('admin.'.$type.'.trash.destroy', $item->id) }}" data-confirm="{{ __('cms.trash.confirm_forever') }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.trash.delete_forever') }}</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $items->links() }}
            @endif
        </div>
    </div>
@endsection
