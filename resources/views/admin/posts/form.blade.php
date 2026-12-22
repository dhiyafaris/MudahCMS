@extends('admin.layouts.app')

@section('title', $isEdit ? __('cms.posts.edit_post') : __('cms.posts.new_post'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ $isEdit ? __('cms.posts.edit_post') : __('cms.posts.new_post') }}</h1>
        </div>
        <div class="btn-group">
            <a href="{{ route('admin.posts.index') }}" class="btn btn-secondary">&larr; {{ __('cms.common.back') }}</a>
            @if($isEdit)
                <a href="{{ $post->publicUrl() }}" target="_blank" rel="noopener" class="btn btn-secondary">
                    {{ __('cms.common.preview') }} &#8599;
                </a>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ $isEdit ? route('admin.posts.update', $post) : route('admin.posts.store') }}" data-save-bar>
        @csrf
        @if($isEdit)
            @method('PUT')
            <input type="hidden" name="edit_version" value="{{ $post->formEditVersion($errors) }}">
        @endif

        <div class="form-layout-sidebar">
            <div>
                <div class="card">
                    <div class="card-body">
                        <div class="form-group">
                            <label class="form-label" for="title">{{ __('cms.posts.field_title') }}</label>
                            <input id="title" type="text" name="title" value="{{ old('title', $post->title) }}" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="slug">{{ __('cms.posts.field_slug') }} ({{ __('cms.common.optional') }})</label>
                            <input id="slug" type="text" name="slug" value="{{ old('slug', $post->slug) }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => 'company-update-2026']) }}">
                            <span class="form-help">{{ __('cms.posts.field_slug_help') }}</span>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="category">{{ __('cms.products.field_category') }} ({{ __('cms.common.optional') }})</label>
                            <input id="category" type="text" name="category" value="{{ old('category', $post->category) }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => __('cms.posts.category_examples')]) }}">
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="excerpt">{{ __('cms.posts.field_excerpt') }}</label>
                            <textarea id="excerpt" name="excerpt" class="form-textarea" rows="3">{{ old('excerpt', $post->excerpt) }}</textarea>
                            <span class="form-help">{{ __('cms.posts.field_excerpt_help') }}</span>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="body">{{ __('cms.posts.field_body') }}</label>
                            <textarea id="body" name="body" data-wysiwyg class="form-textarea">{{ old('body', $post->body) }}</textarea>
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
                            <input id="meta_title" type="text" name="meta_title" value="{{ old('meta_title', $post->meta_title) }}" class="form-control">
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="meta_description">{{ __('cms.posts.field_meta_description') }} ({{ __('cms.common.optional') }})</label>
                            <textarea id="meta_description" name="meta_description" class="form-textarea" rows="3">{{ old('meta_description', $post->meta_description) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div>
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">{{ __('cms.posts.field_status') }}</h2>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label class="form-label" for="status">{{ __('cms.common.status') }}</label>
                            <select id="status" name="status" class="form-select">
                                <option value="draft" {{ old('status', $post->status) === 'draft' ? 'selected' : '' }}>
                                    {{ __('cms.status.draft') }}
                                </option>
                                <option value="published" {{ old('status', $post->status) === 'published' ? 'selected' : '' }}>
                                    {{ __('cms.status.published') }}
                                </option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="published_at">{{ __('cms.posts.field_published_at') }}</label>
                            <input
                                id="published_at"
                                type="datetime-local"
                                name="published_at"
                                value="{{ old('published_at', $post->published_at ? \App\Support\Cms::localTime($post->published_at)->format('Y-m-d\TH:i') : '') }}"
                                class="form-control"
                            >
                            <span class="form-help">{{ __('cms.posts.published_at_help', ['zone' => \App\Support\Cms::siteTimezone()]) }}</span>
                        </div>

                        <button type="submit" class="btn btn-primary" style="width:100%;">
                            {{ $isEdit ? __('cms.common.save') : __('cms.common.create') }}
                        </button>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">{{ __('cms.posts.field_featured_image') }}</h2>
                    </div>
                    <div class="card-body" data-image-picker>
                        @php($featuredVal = old('featured_image', $post->featured_image))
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
