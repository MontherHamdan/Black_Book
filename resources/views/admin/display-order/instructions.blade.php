<p id="display-order-hint" class="text-muted text-end" dir="rtl">
    غيّر ترتيب العرض بالأسهم، ثم اضغط «حفظ الترتيب».
</p>
@if ($errors->has('order') || $errors->has('order.*'))
    <div class="alert alert-danger text-end" dir="rtl" role="alert">
        {{ $errors->first('order') ?: $errors->first('order.*') }}
    </div>
@endif

@if ($itemCount > 1)
    @push('styles')
        <style>
            .display-order-handle { cursor: grab; touch-action: none; }
            .display-order-handle:active { cursor: grabbing; }
            .display-order-ghost { opacity: 0.35; }
        </style>
    @endpush

    @push('scripts')
        <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
        <script>
            (() => {
                const rows = document.getElementById('display-order-table').tBodies[0];
                const orderInput = document.getElementById('display-order-form').elements.namedItem('order');
                const saveButton = document.getElementById('save-display-order');
                const readOrder = () => JSON.stringify(Array.from(rows.rows, row => row.dataset.id));
                const initialOrder = readOrder();

                function refreshPositions() {
                    Array.from(rows.rows).forEach((row, index) => {
                        row.querySelector('[data-position]').textContent = index + 1;
                        row.querySelector('[data-move="up"]').disabled = !row.previousElementSibling;
                        row.querySelector('[data-move="down"]').disabled = !row.nextElementSibling;
                    });
                    orderInput.value = readOrder();
                    saveButton.disabled = orderInput.value === initialOrder;
                }

                rows.addEventListener('click', event => {
                    const button = event.target.closest('[data-move]');
                    if (!button) return;

                    const row = button.closest('tr');
                    const movingUp = button.dataset.move === 'up';
                    const sibling = movingUp ? row.previousElementSibling : row.nextElementSibling;
                    if (!sibling) return;

                    if (movingUp) {
                        sibling.before(row);
                    } else {
                        sibling.after(row);
                    }
                    refreshPositions();
                    (button.disabled ? row.querySelector('[data-move]:enabled') : button)?.focus();
                });

                if (typeof Sortable !== 'undefined') {
                    new Sortable(rows, {
                        handle: '.display-order-handle',
                        animation: 150,
                        ghostClass: 'display-order-ghost',
                        onEnd: refreshPositions,
                    });
                    rows.querySelectorAll('.display-order-handle').forEach(handle => handle.classList.remove('d-none'));
                    document.getElementById('display-order-hint').textContent =
                        'غيّر ترتيب العرض بالسحب أو بالأسهم، ثم اضغط «حفظ الترتيب».';
                }
            })();
        </script>
    @endpush
@endif
