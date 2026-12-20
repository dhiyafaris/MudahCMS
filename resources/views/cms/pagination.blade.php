@if ($paginator->hasPages())
    <nav class="cms-pagination" role="navigation" aria-label="{{ __('cms.front.pagination') }}">
        @if ($paginator->onFirstPage())
            <span class="cms-page-link is-disabled" aria-disabled="true">&larr; {{ __('cms.common.previous') }}</span>
        @else
            <a class="cms-page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">&larr; {{ __('cms.common.previous') }}</a>
        @endif

        <div class="cms-page-numbers">
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="cms-page-ellipsis">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="cms-page-link is-active" aria-current="page">{{ $page }}</span>
                        @else
                            <a class="cms-page-link" href="{{ $url }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach
        </div>

        @if ($paginator->hasMorePages())
            <a class="cms-page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('cms.common.next') }} &rarr;</a>
        @else
            <span class="cms-page-link is-disabled" aria-disabled="true">{{ __('cms.common.next') }} &rarr;</span>
        @endif
    </nav>
@endif
