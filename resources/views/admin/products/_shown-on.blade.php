{{-- Tells the owner whether visitors can see the products, and how to show them. --}}
@php
    $live = array_filter($shownOn, fn ($page) => $page['live']);
    $draft = $live === [] ? ($shownOn[0] ?? null) : null;
@endphp
@if($live !== [])
    <p class="products-shown-on">
        {{ __('cms.products.shown_on') }}
        @foreach($live as $page)
            <a href="{{ $page['url'] }}" target="_blank" rel="noopener">{{ $page['title'] }}</a>{{ $loop->last ? '' : ',' }}
        @endforeach
    </p>
@else
    <div class="alert alert-warning products-notice" role="status">
        <strong>{{ __('cms.products.not_shown') }}</strong>
        @if($draft)
            <p>{{ __('cms.products.not_shown_draft', ['page' => $draft['title']]) }}</p>
            <a href="{{ $draft['url'] }}" class="btn btn-secondary btn-sm">{{ __('cms.products.open_page') }}</a>
        @elseif($structureLocked)
            <p>{{ __('cms.products.not_shown_locked') }}</p>
        @else
            <ol>
                @foreach(__('cms.products.not_shown_steps') as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
            <a href="{{ route('admin.builder.home') }}" class="btn btn-secondary btn-sm">{{ __('cms.products.open_builder') }}</a>
        @endif
    </div>
@endif
