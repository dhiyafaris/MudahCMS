@extends('admin.layouts.app')

@section('title', __('cms.blocks.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.blocks.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.blocks.subtitle') }}</p>
        </div>
        <a href="{{ route('home', ['edit' => 1]) }}" class="btn btn-success">
            &#9998; {{ __('cms.nav.edit_website_live') }}
        </a>
    </div>

    <div class="card">
        <div class="card-body">
            @if($blocks->isEmpty())
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.blocks.empty') }}</p>
            @else
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>{{ __('cms.blocks.key') }}</th>
                                <th>{{ __('cms.blocks.type') }}</th>
                                <th>{{ __('cms.blocks.content_preview') }}</th>
                                <th>{{ __('cms.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($blocks as $block)
                                <tr>
                                    <td>
                                        <code>{{ $block->key }}</code>
                                        <div style="font-size:13px;color:var(--text-muted);">{{ $block->page_group }}</div>
                                    </td>
                                    <td>
                                        <span class="badge badge-neutral">{{ \Illuminate\Support\Facades\Lang::has('cms.blocks.type_'.$block->type) ? __('cms.blocks.type_'.$block->type) : $block->type }}</span>
                                    </td>
                                    <td style="min-width:300px;">
                                        <form method="POST" action="{{ route('admin.blocks.update', $block) }}" style="display:flex;gap:8px;align-items:flex-start;">
                                            @csrf
                                            @method('PUT')
                                            @if($block->type === 'richtext')
                                                <textarea name="content" class="form-textarea" rows="3" style="min-height:80px;font-size:14px;">{{ $block->content }}</textarea>
                                            @else
                                                <input type="text" name="content" value="{{ $block->content }}" class="form-control" style="font-size:14px;">
                                            @endif
                                            <button type="submit" class="btn btn-primary btn-sm">{{ __('cms.common.save') }}</button>
                                        </form>
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('admin.blocks.destroy', $block) }}" data-confirm="{{ __('cms.blocks.confirm_reset') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger-outline btn-sm">
                                                {{ __('cms.blocks.reset_default') }}
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
