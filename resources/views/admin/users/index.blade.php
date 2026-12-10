@extends('admin.layouts.app')

@section('title', __('cms.users.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.users.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.users.subtitle') }}</p>
        </div>
        <a href="{{ route('admin.users.create') }}" class="btn btn-primary">
            + {{ __('cms.users.new_user') }}
        </a>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>{{ __('cms.users.name') }}</th>
                        <th>{{ __('cms.users.email') }}</th>
                        <th>{{ __('cms.users.role') }}</th>
                        <th>{{ __('cms.common.status') }}</th>
                        <th>{{ __('cms.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($users as $user)
                        <tr>
                            <td><strong>{{ $user->name }}</strong></td>
                            <td>{{ $user->email }}</td>
                            <td>
                                <span class="badge {{ $user->isSuperAdmin() ? 'badge-primary' : 'badge-neutral' }}">
                                    {{ $user->roleLabel() }}
                                </span>
                            </td>
                            <td>
                                <span class="badge {{ $user->is_active ? 'badge-success' : 'badge-warning' }}">
                                    {{ $user->is_active ? __('cms.status.active') : __('cms.status.inactive') }}
                                </span>
                            </td>
                            <td>
                                <div class="btn-group">
                                    <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-secondary btn-sm">
                                        {{ __('cms.common.edit') }}
                                    </a>
                                    @if(auth()->id() !== $user->id)
                                        <form method="POST" action="{{ route('admin.users.destroy', $user) }}" onsubmit="return confirm('{{ __('cms.common.confirm_delete') }}');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger-outline btn-sm">
                                                {{ __('cms.common.delete') }}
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
    </div>
@endsection
