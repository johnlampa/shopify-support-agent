@props(['page'])
@if ($page->hasPages())
    <nav class="actions" aria-label="Pages">
        @if ($page->previousPageUrl())<a href="{{ $page->previousPageUrl() }}">Newer</a>@endif
        <span class="muted">Page {{ $page->currentPage() }} of {{ $page->lastPage() }}</span>
        @if ($page->nextPageUrl())<a href="{{ $page->nextPageUrl() }}">Older</a>@endif
    </nav>
@endif
