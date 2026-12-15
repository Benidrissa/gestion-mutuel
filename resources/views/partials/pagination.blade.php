@if ($paginator->hasPages())
    <nav class="actions" aria-label="Pagination">
        @if ($paginator->onFirstPage())
            <span class="btn btn--secondaire btn--petit" aria-disabled="true">{!! __('pagination.previous') !!}</span>
        @else
            <a class="btn btn--secondaire btn--petit" href="{{ $paginator->previousPageUrl() }}" rel="prev">{!! __('pagination.previous') !!}</a>
        @endif
        <span class="muted small">Page {{ $paginator->currentPage() }}@if(method_exists($paginator, 'lastPage')) sur {{ $paginator->lastPage() }}@endif</span>
        @if ($paginator->hasMorePages())
            <a class="btn btn--secondaire btn--petit" href="{{ $paginator->nextPageUrl() }}" rel="next">{!! __('pagination.next') !!}</a>
        @else
            <span class="btn btn--secondaire btn--petit" aria-disabled="true">{!! __('pagination.next') !!}</span>
        @endif
    </nav>
@endif
