@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', $cutOnly ? 'أوامر القص' : 'حجز الطلبات والأكياس')
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/workshop-employee.css') }}?v={{ filemtime(public_path('assets/css/workshop-employee.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/workshop-bags.css') }}?v={{ filemtime(public_path('assets/css/workshop-bags.css')) }}">
@endpush
@section('actions')
    @if($manager)
        <a class="ws-button ghost" href="{{ route('workshop.season') }}">أمر تجهيز للمخزون</a>
        <a href="{{ route('workshop.production') }}">الإنتاج والاحتياج</a>
    @endif
    @if(!$cutOnly || $history->total())<a href="#history">سجل الأكياس</a>@endif
    <a href="{{ route('workshop.index') }}">المهام والمتابعة</a>
@endsection
@section('workshop_content')
@include('inventory_sashes.workshop.bag-locations')
@if($createdBags->isNotEmpty())
    <section class="stack">
        <h2>جهّز كيسًا لكل مرحلة</h2>
        @foreach($createdBags as $id => $destination)
            <a class="ws-button" href="{{ route('workshop.bags.label', $id) }}">طباعة كيس #{{ $id }} · {{ $names[$destination] }}</a>
        @endforeach
    </section>
@endif
@if($cutOnly || $cuts->isNotEmpty())
    @php($shelves = $places->where('kind', 'plain')->whereNull('order_id'))
    <section class="stack cut-work">
        <div class="ws-row">
            <h2>{{ $cutOnly ? 'شغلي' : 'أوامر القص' }}</h2>
            <span class="tag">إجمالي المطلوب {{ $cuts->sum('quantity') }} قطعة</span>
        </div>
        @forelse($cuts as $cut)
            <form class="entry ws-row cut-row" method="post" action="{{ route('workshop.bags.finish') }}"
                  data-confirm="تأكيد تسجيل الكمية المنجزة؟">
                @csrf
                <input type="hidden" name="stage_id" value="{{ $cut->stage_id }}">
                <input type="hidden" name="jobs[]" value="{{ $cut->id }}">
                <div class="cut-spec">
                    <b>{{ $cut->label }}</b>
                    <small>
                        @if($cut->for_orders){{ $cut->for_orders }} لتغطية نقص الطلبات@endif
                        @if($cut->for_orders && $cut->for_orders < $cut->quantity) · @endif
                        @if($cut->for_orders < $cut->quantity){{ $cut->quantity - $cut->for_orders }} للمخزون@endif
                    </small>
                </div>
                <div class="cut-required">المطلوب <strong>{{ $cut->quantity }} قطعة</strong></div>
                @if($cut->to_shelf && $shelves->count() > 1)
                    <label class="cut-place">موقع تخزين المقصوص
                        <select name="shelf">
                            @foreach($shelves as $place)
                                <option value="{{ $place->id }}">@include('inventory_sashes.workshop.inventory-place')</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <label class="cut-quantity">الكمية المنجزة
                    <input type="number" inputmode="numeric" name="quantity" min="1" max="{{ $cut->quantity }}"
                           step="1" required value="{{ $cut->quantity }}">
                </label>
                <button type="submit">
                    <i class="mdi mdi-check" aria-hidden="true"></i> تسجيل المنجز
                </button>
            </form>
        @empty
            <p>لا توجد أوامر قص حاليًا. ستظهر الأوامر الجديدة هنا تلقائيًا.</p>
        @endforelse
    </section>
@endif
@if($stages->isNotEmpty() && !$cutOnly)
    <section class="stack bag-scan">
        <h2><i class="mdi mdi-qrcode-scan" aria-hidden="true"></i> استلام كيس</h2>
        <p>امسح الرمز لبدء العمل على كل طلبات الكيس بحسابك.</p>
        <form class="fields" method="post" action="{{ route('workshop.bags.receive') }}" id="bag-scan">
            @csrf
            <button type="button" data-camera hidden><i class="mdi mdi-camera-outline" aria-hidden="true"></i> مسح الكود</button>
            <button class="ghost" type="button" data-photo hidden>قراءة صورة QR</button>
            <input type="file" accept="image/*" data-image hidden>
            <label>كود الكيس<input name="code" dir="ltr" required maxlength="64" autocomplete="off" placeholder="BB-…" spellcheck="false"></label>
            <button type="submit">استلام الكيس</button>
        </form>
        <video playsinline muted hidden></video>
        <p role="status" data-message hidden></p>
    </section>
    @foreach([true, false] as $mine)
        @php($groups = $jobs->filter(fn ($job) => (bool) $job->first()->worker_id === $mine)->groupBy(fn ($job) => $job->first()->stage_id))
        <section class="stack">
            <div class="ws-row">
                <h2>{{ $mine ? 'شغلي' : 'متاح للحجز' }}</h2>
                <span class="tag {{ $mine ? '' : 'ghost' }}">{{ $groups->sum(fn ($group) => $group->count()) }}</span>
            </div>
            @forelse($groups as $stage => $group)
                @php($selectionId = ($mine ? 'finish-' : 'claim-').$stage)
                @php($sewing = \App\Services\InventorySashes\WorkshopBlanks::sewing(request()->attributes->get('workshopStages')->firstWhere('id', $stage)))
                <div class="entry stack bag-selection">
                    <div class="ws-row">
                        <h3>{{ $names[$stage] }}</h3>
                        @if($group->count() > 1)
                            <input type="search" class="bag-search" data-filter placeholder="رقم الطلب أو الاسم أو المواصفات" aria-label="بحث في {{ $names[$stage] }}">
                        @endif
                        <label class="push"><input type="checkbox" data-all> تحديد الكل</label>
                    </div>
                    @foreach($group as $job)
                        @php($unit = $job->first())
                        @php($picked = $job->where('stock_pick', true)->count())
                        <div class="bag-job" data-search="{{ $unit->order_id ?? $unit->sewing_run_id ?? $unit->batch_id }} {{ $unit->customer }} {{ $job->pluck('label')->unique()->join(' ') }}">
                            <label>
                                <input type="checkbox" name="jobs[]" form="{{ $selectionId }}" value="{{ $unit->id }}"
                                       data-quantity="{{ $job->count() }}" data-pick="{{ $picked }}" @if($unit->help_id) disabled data-waiting @endif>
                                <span>
                                    @if($unit->order_id)
                                        طلب #{{ $unit->order_id }} · {{ $unit->customer }}
                                    @else
                                        تجهيز للمخزون #{{ $unit->sewing_run_id }}
                                    @endif
                                    <small>{{ $job->pluck('label')->unique()->join(' / ') }}</small>
                                </span>
                                <span class="tag ghost push">{{ $job->count() }} قطعة</span>
                            </label>
                            @if(!$unit->order_id && $unit->sewing_run_id && $job->count() > 1)
                                <label class="ws-row">{{ $mine ? 'الكمية المنجزة' : 'الكمية للحجز' }}
                                    <input type="number" style="width:7rem" data-run-amount form="{{ $selectionId }}"
                                           name="amounts[{{ $unit->id }}]" min="1" max="{{ $job->count() }}"
                                           required value="{{ $job->count() }}" disabled>
                                </label>
                            @endif
                            @if($picked)
                                <div class="ws-row">
                                    <span class="tag">جاهز من المخزون {{ $picked }}</span>
                                    @if($picked === $job->count())
                                        <b>تجهيز كيس فقط</b>
                                    @else
                                        <b>{{ $sewing ? 'مطلوب خياطته' : 'مطلوب تنفيذه' }} {{ $job->count() - $picked }}</b>
                                    @endif
                                </div>
                                @if($mine && $picked === $job->count())
                                    <p>اجمع القطع من الرفوف الموضحة وضعها في الكيس. لن تُحسب عمولة إضافية.</p>
                                @elseif($mine)
                                    <p>ضع القطع الجاهزة مع القطع التي أنهيتها في نفس الكيس. تُحسب العمولة على الشغل الجديد فقط.</p>
                                @endif
                            @endif
                            @if($mine)
                                @foreach($job->whereNotNull('location_id')->groupBy(fn ($u) => $u->location_id.'-'.$u->stock_pick.'-'.$u->line_id) as $items)
                                    @php($place = $places[$items->first()->location_id])
                                    <div class="ws-row">
                                        <span class="tag">{{ $items->count() }} × ستاند {{ $place->stand }} {{ $place->shelf }}</span>
                                        @if($picked)
                                            <span>{{ $items->first()->stock_pick ? 'جاهز للكيس' : 'للتنفيذ' }} · {{ $items->first()->label }}</span>
                                        @endif
                                    </div>
                                @endforeach
                                @if($unit->order_id)
                                    @php($jobLines = $job->groupBy('line_id'))
                                    <details @if($group->count() === 1) open @endif>
                                        <summary>تفاصيل التنفيذ</summary>
                                        @foreach($jobLines as $line => $items)
                                            <b>@if($jobLines->count() > 1)البند #{{ $line }} · @endif الكمية {{ $items->count() }}
                                                @if($picked) · جاهز {{ $items->where('stock_pick', true)->count() }} · للتنفيذ {{ $items->where('stock_pick', false)->count() }} @endif
                                            </b>
                                            @include('inventory_sashes.workshop.employee-product', ['card' => $cards[$line]])
                                        @endforeach
                                    </details>
                                    @if($helpStages->contains($stage))
                                        @include('inventory_sashes.workshop.bag-help')
                                    @endif
                                @endif
                            @endif
                        </div>
                    @endforeach
                    <p data-empty hidden>ما في نتائج مطابقة.</p>
                    <form class="ws-row bag-submit" id="{{ $selectionId }}" method="post"
                          action="{{ route($mine ? 'workshop.bags.finish' : 'workshop.bags.claim') }}"
                          @if($mine) data-confirm="تأكيد إنهاء الشغل المحدد وتسجيل الإنجاز والعمولة؟" @endif>
                        @csrf
                        <input type="hidden" name="stage_id" value="{{ $stage }}">
                        @if($mine && $group->contains(fn ($job) => !$job->first()->order_id))
                            <label>موقع تخزين المخزون المنجز
                                <select name="shelf">
                                    @foreach($places->where('kind','plain')->whereNull('order_id') as $place)
                                        <option value="{{ $place->id }}">@include('inventory_sashes.workshop.inventory-place')</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                        <b data-summary aria-live="polite"></b>
                        <button class="push" type="submit">{{ $mine ? 'إنهاء المحدد وتسليمه' : 'حجز المحدد' }}</button>
                    </form>
                </div>
            @empty
                <p>{{ $mine ? 'احجز طلبًا أو امسح كود كيس حتى يظهر شغلك هنا.' : 'لا توجد طلبات جديدة جاهزة للحجز في مراحلك.' }}</p>
            @endforelse
        </section>
    @endforeach
@endif
@if($manager)
    <section id="progress" class="stack">
        <h2>متابعة مراحل الإنتاج</h2>
        @forelse($progress as $item)
            <div class="entry ws-row">
                @if($item->order_id)
                    <a href="{{ route('workshop.order', $item->order_id) }}">طلب #{{ $item->order_id }}</a>
                @else
                    <b>{{ $item->sewing_run_id ? 'تجهيز للمخزون #'.$item->sewing_run_id : 'أمر قص #'.$item->batch_id }}</b>
                @endif
                <span>{{ $item->label }} × {{ $item->qty }}</span>
                @if(!$item->order_id && !$item->sewing_run_id && !$item->name)
                    <span class="tag danger push">حدّد موظفًا واحدًا مفعّلًا لمرحلة {{ $names[$item->stage_id] }} لإسناد الأمر تلقائيًا.</span>
                @elseif($item->stock_pick)
                    <span class="tag push">{{ $item->name ? 'تجهيز الكيس · '.$item->name : 'بانتظار تجهيز الكيس' }}</span>
                @else
                    <span class="tag {{ $item->name ? '' : 'ghost' }} push">
                        {{ $item->name ? $names[$item->stage_id].' · '.$item->name : 'بانتظار البدء بمرحلة '.$names[$item->stage_id] }}
                    </span>
                @endif
                @if($item->bag_id)<a href="{{ route('workshop.bags.label', $item->bag_id) }}">كيس #{{ $item->bag_id }}</a>@endif
            </div>
        @empty
            <p>لا يوجد شغل مفتوح حاليًا.</p>
        @endforelse
        @include('inventory_sashes.workshop.pages', ['pages' => $progress])
    </section>
@endif
@if(!$cutOnly || $history->total())
<section class="stack" id="history">
    <h2>سجل الأكياس</h2>
    @forelse($history as $bag)
        <div class="entry">
            <div class="ws-row">
                <b>كيس #{{ $bag->id }} · من {{ $names[$bag->from_stage] }} إلى {{ $names[$bag->to_stage] }}</b>
                <span class="tag {{ $bag->received_at ? '' : 'ghost' }}">{{ $bag->received_at ? 'استلمه '.$bag->recipient : 'بانتظار البدء بمرحلة '.$names[$bag->to_stage] }}</span>
                @if(!$bag->received_at && ($manager || $bag->created_by === auth()->id()))
                    <a class="ws-button push" href="{{ route('workshop.bags.label', $bag->id) }}">طباعة QR</a>
                @endif
            </div>
            <small>سلّمه {{ $bag->sender }} · <bdi>{{ $bag->created_at }}</bdi> @if($bag->received_at) · استلام <bdi>{{ $bag->received_at }}</bdi>@endif</small>
            <details>
                <summary>{{ $contents[$bag->id]->unique('order_id')->count() }} طلب · {{ $contents[$bag->id]->sum('quantity') }} قطعة</summary>
                @foreach($contents[$bag->id] as $line)
                    <div>#{{ $line->order_id }} · {{ $line->customer }} · {{ $line->name }} × {{ $line->quantity }}</div>
                @endforeach
            </details>
        </div>
    @empty
        <p>ستظهر هنا الأكياس التي سلّمتها أو استلمتها.</p>
    @endforelse
    @include('inventory_sashes.workshop.pages', ['pages' => $history])
</section>
@endif
@endsection
@push('scripts')
    @unless($cutOnly)
        <script src="{{ asset('assets/libs/workshop-qr/jsQR.js') }}" defer></script>
    @endunless
    <script src="{{ asset('assets/js/workshop-bags.js') }}?v={{ filemtime(public_path('assets/js/workshop-bags.js')) }}" defer></script>
@endpush
