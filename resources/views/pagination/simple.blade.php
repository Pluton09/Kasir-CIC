@if ($paginator->hasPages())
    <nav class="pagination" role="navigation" aria-label="Navigasi halaman">
        @if ($paginator->onFirstPage())
            <span class="chip disabled">Sebelumnya</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" class="chip" rel="prev">Sebelumnya</a>
        @endif

        <span class="pagination-info">
            Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}
            · {{ $paginator->total() }} data
        </span>

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" class="chip" rel="next">Berikutnya</a>
        @else
            <span class="chip disabled">Berikutnya</span>
        @endif
    </nav>
@endif
