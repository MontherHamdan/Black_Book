<div class="dropdown">
    <button class="btn btn-sm btn-light border dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="إجراءات {{ $label }}">
        الإجراءات
    </button>
    <ul class="dropdown-menu dropdown-menu-end text-end">
        @isset($links)
            @foreach($links as $title => $href)<li><a class="dropdown-item" href="{{ $href }}">{{ $title }}</a></li>@endforeach
        @endisset
        <li><a class="dropdown-item" href="{{ $editUrl }}"><i class="mdi mdi-pencil-outline text-primary"></i> تعديل</a></li>
        <li><hr class="dropdown-divider"></li>
        <li>
            <form method="POST" action="{{ $deleteUrl }}" data-confirm="حذف {{ $label }}؟" onsubmit="return confirm(this.dataset.confirm)">
                @csrf @method('DELETE')
                <button class="dropdown-item text-danger"><i class="mdi mdi-trash-can-outline"></i> حذف</button>
            </form>
        </li>
    </ul>
</div>
