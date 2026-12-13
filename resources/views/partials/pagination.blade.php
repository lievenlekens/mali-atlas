@if ($paginator->hasPages())
<ul class="pagination">
  @if (! $paginator->onFirstPage())<li><a href="{{ $paginator->previousPageUrl() }}">‹ Vorige</a></li>@endif
  <li class="muted"><span>Pagina {{ $paginator->currentPage() }} van {{ $paginator->lastPage() }}</span></li>
  @if ($paginator->hasMorePages())<li><a href="{{ $paginator->nextPageUrl() }}">Volgende ›</a></li>@endif
</ul>
@endif
