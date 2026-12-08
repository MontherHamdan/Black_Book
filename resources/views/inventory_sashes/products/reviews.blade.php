        @if($reviews->isNotEmpty())
            <p>متوسط التقييم {{ number_format($reviews->avg('rating'), 1) }} من 5</p>
            @foreach($reviews as $review)
                <article class="border-top py-2">
                    <strong>{{ $review->name }}</strong> · {{ $review->rating }}/5
                    <p>{{ $review->comment }}</p>
                    @if($manageReviews)
                    <details class="mb-2"><summary class="text-primary">تعديل التقييم</summary>
                        <form class="mt-2" method="POST" action="{{ route('inventory-sashes.products.updateReview', [$product, $review->id]) }}">
                            @csrf @method('PATCH')
                            <label>التقييم<input class="form-control" type="number" min="1" max="5" name="rating" value="{{ $review->rating }}" required></label>
                            <label>الرأي<textarea class="form-control" name="comment" maxlength="5000">{{ $review->comment }}</textarea></label>
                            <button class="btn btn-sm btn-primary">حفظ</button>
                        </form>
                    </details>
                    <form method="POST" action="{{ route('inventory-sashes.products.removeReview', [$product, $review->id]) }}" onsubmit="return confirm('حذف التقييم؟')">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">حذف التقييم</button>
                    </form>
                    @endif
                </article>
            @endforeach
        @else
            <p class="text-muted">لا توجد آراء لهذا المنتج بعد.</p>
        @endif
        @if($manageReviews && $customers->isNotEmpty())
            <form method="post" action="{{ route('inventory-sashes.products.reviews', $product) }}">
                @csrf
                <label class="d-block mb-2">العميل<select class="form-select" name="customer_id" data-search-select="ابحث عن عميل" required>
                    <option value=""></option>
                    @foreach($customers as $customer)<option value="{{ $customer->id }}" @selected(old('customer_id') == $customer->id)>{{ $customer->name }}</option>@endforeach
                </select></label>
                <label>التقييم من 5<input class="form-control" type="number" name="rating" min="1" max="5" required></label>
                <label class="d-block my-2">رأي العميل<textarea class="form-control" name="comment" maxlength="5000"></textarea></label>
                <button class="btn btn-outline-primary">تسجيل رأي العميل</button>
            </form>
        @elseif($manageReviews)<p>لا يوجد عملاء مسجّلون.</p>
        @elseif($product->exists)<a href="{{ route('inventory-sashes.products.show', $product) }}#reviews">إدارة آراء العملاء</a>@endif
