@if($pages->hasPages())
<div class="ws-row entry">
    @if(!$pages->onFirstPage())<a href="{{ $pages->previousPageUrl() }}">السابق</a>@endif
    <small>صفحة {{ $pages->currentPage() }} من {{ $pages->lastPage() }}</small>
    @if($pages->hasMorePages())<a href="{{ $pages->nextPageUrl() }}">التالي</a>@endif
</div>
@endif
