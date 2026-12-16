@if ($paginator->hasPages())
    <nav class="pagination" aria-label="{{ __('Pages') }}">
        @if ($paginator->onFirstPage())
            <span class="btn is-disabled" aria-disabled="true">{{ __('Previous') }}</span>
        @else
            <a class="btn" href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('Previous') }}</a>
        @endif

        <span class="muted">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} · {{ $paginator->total() }} tickets</span>

        @if ($paginator->hasMorePages())
            <a class="btn" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('Next') }}</a>
        @else
            <span class="btn is-disabled" aria-disabled="true">{{ __('Next') }}</span>
        @endif
    </nav>
@endif
