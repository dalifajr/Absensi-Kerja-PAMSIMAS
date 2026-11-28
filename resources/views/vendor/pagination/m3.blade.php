@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Navigasi Halaman" style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
        <div style="font-size:13px; color:var(--on-surface-variant); font-weight:600;">
            Halaman <strong>{{ $paginator->currentPage() }}</strong> dari <strong>{{ $paginator->lastPage() }}</strong>
            ({{ $paginator->total() }} data)
        </div>

        <div style="display:flex; gap:8px;">
            @if ($paginator->onFirstPage())
                <span class="btn btn-outlined btn-sm" style="opacity:0.45; pointer-events:none;" aria-disabled="true">Sebelumnya</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn btn-outlined btn-sm">Sebelumnya</a>
            @endif

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn btn-primary btn-sm">Berikutnya</a>
            @else
                <span class="btn btn-outlined btn-sm" style="opacity:0.45; pointer-events:none;" aria-disabled="true">Berikutnya</span>
            @endif
        </div>
    </nav>
@endif
