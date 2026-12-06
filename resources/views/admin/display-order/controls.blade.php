@if ($reordering)
    <a href="{{ $indexUrl }}" class="btn btn-outline-secondary">إلغاء</a>
    <form id="display-order-form" action="{{ $updateUrl }}" method="POST">
        @csrf
        @method('PUT')
        <input type="hidden" name="order">
        <button id="save-display-order" type="submit" class="btn btn-primary" disabled>حفظ الترتيب</button>
    </form>
@elseif ($itemCount > 1)
    <a href="{{ $reorderUrl }}" class="btn btn-outline-primary rounded-pill px-4">
        <i class="fas fa-sort me-2" aria-hidden="true"></i> ترتيب العرض
    </a>
@endif
