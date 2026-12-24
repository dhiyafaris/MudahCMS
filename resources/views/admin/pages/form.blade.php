@extends('admin.layouts.app')

@section('title', $isEdit ? __('cms.pages.edit_page') : __('cms.pages.new_page'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ $isEdit ? __('cms.pages.edit_page') : __('cms.pages.new_page') }}</h1>
        </div>
        <div class="btn-group">
            <a href="{{ route('admin.pages.index') }}" class="btn btn-secondary">&larr; {{ __('cms.common.back') }}</a>
            @if($isEdit)
                <a href="{{ $page->publicUrl() }}" target="_blank" rel="noopener" class="btn btn-secondary">
                    {{ __('cms.common.preview') }} &#8599;
                </a>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ $isEdit ? route('admin.pages.update', $page) : route('admin.pages.store') }}" data-save-bar>
        @csrf
        @if($isEdit)
            @method('PUT')
            <input type="hidden" name="edit_version" value="{{ $page->formEditVersion($errors) }}">
        @endif

        <div class="form-layout-sidebar">
            <div>
                <div class="card">
                    <div class="card-body">
                        <div class="form-group">
                            <label class="form-label" for="title">{{ __('cms.pages.field_title') }}</label>
                            <input id="title" type="text" name="title" value="{{ old('title', $page->title) }}" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="slug">{{ __('cms.pages.field_slug') }} ({{ __('cms.common.optional') }})</label>
                            @php($structureLocked = \App\Support\PageBuilder\BuilderPolicy::isStructureLockedFor(auth()->user()))
                            <input id="slug" type="text" name="slug" value="{{ old('slug', $page->slug) }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => 'about-us']) }}" @if($structureLocked) readonly @endif>
                            <span class="form-help">{{ $structureLocked ? __('cms.pages.structure_locked') : __('cms.pages.field_slug_help') }}</span>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            @if($isEdit && $page->hasSections())
                                <span class="form-label">{{ __('cms.pages.field_body') }}</span>
                                <p class="form-help">{{ __('cms.pages.body_in_builder') }}</p>
                                <a href="{{ route('admin.builder.edit', $page) }}" class="btn btn-secondary btn-sm">{!! cms_icon('edit', 14) !!} {{ __('cms.builder.open_builder_btn') }}</a>
                            @else
                                <label class="form-label" for="body">{{ __('cms.pages.field_body') }}</label>
                                <textarea id="body" name="body" data-wysiwyg class="form-textarea">{{ old('body', $page->body) }}</textarea>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">{{ __('cms.posts.seo_section') }}</h2>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label class="form-label" for="meta_title">{{ __('cms.posts.field_meta_title') }} ({{ __('cms.common.optional') }})</label>
                            <input id="meta_title" type="text" name="meta_title" value="{{ old('meta_title', $page->meta_title) }}" class="form-control">
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="meta_description">{{ __('cms.posts.field_meta_description') }} ({{ __('cms.common.optional') }})</label>
                            <textarea id="meta_description" name="meta_description" class="form-textarea" rows="3">{{ old('meta_description', $page->meta_description) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div>
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">{{ __('cms.pages.field_status') }}</h2>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label class="form-label" for="status">{{ __('cms.common.status') }}</label>
                            <select id="status" name="status" class="form-select">
                                <option value="published" {{ old('status', $page->status) === 'published' ? 'selected' : '' }}>
                                    {{ __('cms.status.published') }}
                                </option>
                                <option value="draft" {{ old('status', $page->status) === 'draft' ? 'selected' : '' }}>
                                    {{ __('cms.status.draft') }}
                                </option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-check">
                                <input type="checkbox" name="show_in_nav" value="1" {{ ($structureLocked ? $page->show_in_nav : cms_ticked('show_in_nav', $page->show_in_nav, 'status')) ? 'checked' : '' }} @if($structureLocked) disabled @endif>
                                <span>{{ __('cms.pages.field_show_in_nav') }}</span>
                            </label>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="nav_order">{{ __('cms.pages.field_nav_order') }}</label>
                            <input id="nav_order" type="number" min="0" max="999" name="nav_order" value="{{ old('nav_order', $page->nav_order ?? 0) }}" class="form-control" @if($structureLocked) readonly @endif>
                            <span class="form-help">{{ __('cms.pages.field_nav_order_help') }}</span>
                        </div>

                        <button type="submit" class="btn btn-primary" style="width:100%;">
                            {{ $isEdit ? __('cms.common.save') : __('cms.common.create') }}
                        </button>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">{{ __('cms.pages.field_featured_image') }}</h2>
                    </div>
                    <div class="card-body" data-image-picker>
                        @php($featuredVal = old('featured_image', $page->featured_image))
                        <input type="hidden" name="featured_image" value="{{ $featuredVal }}">

                        <div class="image-field-preview" data-image-preview {{ $featuredVal ? '' : 'hidden' }}>
                            <img src="{{ $featuredVal ? \App\Support\Cms::resolvePublicUrl($featuredVal) : '' }}" alt="">
                        </div>

                        <div class="btn-group">
                            <button type="button" class="btn btn-secondary btn-sm" data-choose-image>
                                {{ __('cms.common.choose_image') }}
                            </button>
                            <button type="button" class="btn btn-danger-outline btn-sm" data-remove-image {{ $featuredVal ? '' : 'hidden' }}>
                                {{ __('cms.common.remove_image') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection
