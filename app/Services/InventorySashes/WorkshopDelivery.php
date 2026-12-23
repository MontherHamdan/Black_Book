<?php

namespace App\Services\InventorySashes;

use App\Models\DiscountCode;
use App\Models\Order;
use App\Traits\LogesTechsIntegration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkshopDelivery
{
    use LogesTechsIntegration;

    public static function placeLabel(object $order): string
    {
        $destination = json_decode($order->destination ?? '{}');

        return match ($destination->institution_type ?? null) {
            'university' => 'جامعة',
            'college' => 'كلية',
            default => 'عنوان',
        };
    }

    /** Use the same active, linked locations for the form preview and the waybill. */
    private static function locations(): Builder
    {
        return DB::table('areas as a')->join('cities as c', 'c.id', 'a.city_id')
            ->join('governorates as g', 'g.id', 'c.governorate_id')
            ->where('a.is_active', true)->where('c.is_active', true)->where('g.is_active', true)
            ->where('a.logestechs_id', '>', 0)->where('c.logestechs_id', '>', 0)->where('g.logestechs_id', '>', 0)
            ->select(['a.id as area_id', 'c.id as city_id', 'g.id as governorate_id',
                'a.name_ar as area', 'c.name_ar as town', 'g.name_ar as governorate',
                'a.logestechs_id as village', 'c.logestechs_id as city', 'g.logestechs_id as region']);
    }

    public static function campuses(): array
    {
        $lists = [];
        foreach (['university' => 'universities', 'college' => 'diplomas'] as $type => $table) {
            $lists[$type] = DB::table($table.' as school')
                ->leftJoinSub(self::locations(), 'location', fn ($join) => $join
                    ->on('location.area_id', 'school.area_id')
                    ->on('location.city_id', 'school.city_id')
                    ->on('location.governorate_id', 'school.governorate_id'))
                ->orderBy('school.name')->get(['school.id', 'school.name', 'location.governorate', 'location.town', 'location.area']);
        }

        return $lists;
    }

    public static function formDefaults(object $order): array
    {
        $place = json_decode($order->destination ?? '{}');
        if ($order->is_group) {
            return ['delivery_target' => 'group'];
        }
        if (isset($place->institution_type)) {
            return ['delivery_target' => $place->institution_type, 'institution_id' => $place->institution_id];
        }
        $location = isset($place->village) ? self::locations()->where('a.logestechs_id', $place->village)
            ->where('c.logestechs_id', $place->city)->where('g.logestechs_id', $place->region)->first() : null;
        $address = $order->address;
        if ($location) {
            $prefix = implode('، ', array_filter([$location->governorate, $location->town, $location->area]));
            if (str_starts_with($address, $prefix)) {
                $address = preg_replace('/^،\s*/u', '', substr($address, strlen($prefix)));
            }
        }

        return ['delivery_target' => 'home', 'address' => $address, 'area_id' => $location?->area_id,
            'city_id' => $location?->city_id, 'governorate_id' => $location?->governorate_id];
    }

    /** Resolve carrier IDs from the linked local directory, never from the browser. */
    public static function destination(array $input, ?DiscountCode $code = null): array
    {
        $group = $code?->is_group ? $code : null;
        $label = '';
        $campus = [];
        if ($group) {
            $target = $group->deliveryTarget();
            $location = $group;
            $name = $group->code_name ?: 'مجموعة '.$group->discount_code;
            $phone = $group->user_phone_number;
            $second = $group->delivery_number_two ?? '';
        } else {
            $target = $input['delivery_target'];
            $location = (object) $input;
            $name = $input['customer'];
            $phone = $input['phone'];
            $second = $input['second_phone'] ?? '';
        }
        if ($target === 'university') {
            $table = ! $group && $input['institution_type'] === 'college' ? 'diplomas' : 'universities';
            $location = DB::table($table)->find($group?->university_id ?? $input['institution_id']);
            WorkshopStock::check((bool) $location, 'اختر جامعة أو كلية متاحة.');
            $label = $location->name;
            $campus = ['institution_type' => $table === 'diplomas' ? 'college' : 'university', 'institution_id' => $location->id];
        }
        $recipient = compact('name', 'phone', 'second', 'target') + $campus;
        if ($code?->is_workshop_demo) {
            $recipient['training'] = true;
        }
        $address = self::locations()
            ->where('a.id', $location->area_id ?? null)->where('c.id', $location->city_id ?? null)
            ->where('g.id', $location->governorate_id ?? null)->first();
        if ($campus && filled($phone) && ! $address) {
            // Universities in the old directory can be selected before the carrier mapping is set up.
            return $recipient + ['address' => $label, 'region' => null];
        }
        WorkshopStock::check($address && filled($phone),
            $group ? 'بيانات توصيل المجموعة غير مكتملة. راجع مسؤول المجموعة.' : 'العنوان غير مربوط بشركة التوصيل. اختر عنوانًا آخر.');
        $description = implode('، ', array_filter([$label, $address->governorate, $address->town, $address->area,
            $group ? null : ($input['address'] ?? null)]));
        WorkshopStock::check(mb_strlen($description) <= 500, 'اختصر وصف العنوان.');

        return $recipient + [
            'address' => $description, 'region' => $address->region, 'city' => $address->city, 'village' => $address->village,
        ];
    }

    public static function assertCollected(Collection $members): int
    {
        $ids = $members->pluck('id');
        $lines = DB::table('workshop_lines')->whereIn('order_id', $ids)->get();
        $picked = DB::table('workshop_units')->whereIn('line_id', $lines->pluck('id'))
            ->whereNull('stage_id')->whereNull('withdrawal_id')->whereNotNull('picked_at')->selectRaw('line_id, count(*) as qty')
            ->groupBy('line_id')->pluck('qty', 'line_id');
        WorkshopStock::check($lines->pluck('order_id')->unique()->count() === $members->count()
            && $lines->every(fn ($l) => (int) $picked->get($l->id) === $l->quantity), 'أكمل تجميع كل القطع قبل إرسال الشحنة.');

        return $lines->sum('quantity');
    }

    public function dispatch(int $id, int $actor, ?string $revision = null): void
    {
        if ($revision !== null) {
            $pending = DB::table('workshop_orders')->where('is_group', true)->whereNull('shipment_id')->find($id);
            WorkshopStock::check((bool) $pending, 'تغيّرت الدفعة. راجع الطلبات مجددًا.');
            app(WorkshopPricing::class)->approve($pending->discount_code_id, $revision, $actor, $id);
        }

        // Immutable membership and a stable invoice allow recovery if the carrier answers after a timeout.
        DB::transaction(function () use ($id, $actor) {
            $candidate = DB::table('workshop_orders')->find($id);
            abort_unless($candidate, 404);
            $shipment = $candidate->shipment_id;
            WorkshopStock::check(! $candidate->is_group || $shipment, 'اعتمد دفعة المجموعة أولًا.');
            $members = $this->lockMembers($candidate);
            $ids = $members->pluck('id');
            WorkshopStock::check($ids->contains($id) && ! $members->contains(fn ($o) => $o->dispatched_at || $o->logestechs_order_id),
                'هذه الشحنة خرجت للتوصيل مسبقًا.');
            $quantity = self::assertCollected($members);

            $waybill = null;
            // Never send practice orders to the carrier, even when credentials are configured.
            $training = $members->filter(fn ($member) => json_decode($member->destination ?? '{}')->training ?? false);
            WorkshopStock::check($training->isEmpty() || $training->count() === $members->count(),
                'لا يمكن شحن طلبات التدريب مع الطلبات الفعلية.');
            if ($candidate->subtotal_cents !== null && $training->isEmpty()) {
                WorkshopStock::check(filled(config('services.logestechs.email')) && filled(config('services.logestechs.password')),
                    'أكمل إعدادات حساب شركة التوصيل أولًا.');
                $destination = json_decode($members->first()->destination, true, flags: JSON_THROW_ON_ERROR);
                if (! $shipment && ! $destination['region']) {
                    $destination = self::destination($destination + ['delivery_target' => 'university', 'customer' => $candidate->customer, 'second_phone' => $candidate->second_phone]);
                    if ($destination['region']) {
                        DB::table('workshop_orders')->where('id', $id)->update([
                            'destination' => json_encode($destination, JSON_THROW_ON_ERROR), 'address' => $destination['address'],
                        ]);
                    }
                }
                WorkshopStock::check((bool) $destination['region'], 'اربط الجامعة أو الكلية بمنطقة التوصيل قبل إصدار البوليصة.');
                $total = $members->sum(fn ($o) => WorkshopPayment::due($o));
                $invoice = $shipment ? 'WS-G-'.$shipment : 'WS-'.$id;
                $cancellation = DB::table('workshop_waybill_cancellations')->where('reference_order_id', $ids->first())->max('id');
                if ($cancellation) {
                    $invoice .= '-R'.$cancellation;
                }
                $result = $this->sendLogesTechsPackage($invoice, $members->count(),
                    $total / 100, 'ملابس تخرج · '.$quantity.' قطعة', $destination);
                $waybill = $result['data']['id'] ?? null;
                WorkshopStock::check($result['success'] && (is_int($waybill) || is_string($waybill))
                    && filled($waybill) && strlen((string) $waybill) <= 80,
                    'لم تؤكّد شركة التوصيل رقم البوليصة. بقيت الطلبات في المشغل. تحقق من الشحنة قبل إعادة المحاولة.');
            }
            DB::table('workshop_orders')->whereIn('id', $ids)->update([
                'status' => Order::STATUS_OUT_FOR_DELIVERY,
                'logestechs_order_id' => $waybill, 'dispatched_by' => $actor, 'dispatched_at' => now(),
            ]);
            DB::table('workshop_locations')->whereIn('order_id', $ids)->update(['order_id' => null]);
        });
    }

    private function lockMembers(object $order): Collection
    {
        return DB::table('workshop_orders')
            ->when($order->shipment_id, fn ($q) => $q->where('shipment_id', $order->shipment_id), fn ($q) => $q->where('id', $order->id))
            ->orderBy('id')->lockForUpdate()->get();
    }

    /** Cancel the waybill, keeping the approved student list, totals and picked units intact. */
    public function cancel(int $id, string $waybill, int $actor): void
    {
        DB::transaction(function () use ($id, $waybill, $actor) {
            $order = DB::table('workshop_orders')->find($id);
            abort_unless($order, 404);
            $members = $this->lockMembers($order);
            WorkshopStock::check($members->isNotEmpty() && $members->every(fn ($member) => $member->dispatched_at && $member->logestechs_order_id === $waybill), 'تغيّرت البوليصة. حدّث الصفحة وراجع الشحنة.');
            $result = $this->cancelLogesTechsShipment($waybill);
            WorkshopStock::check($result['success'], 'لم تؤكد شركة التوصيل إلغاء البوليصة. لم تتغير حالة الطلبات.');
            DB::table('workshop_waybill_cancellations')->insert([
                'reference_order_id' => $members->first()->id, 'waybill' => $waybill, 'canceled_by' => $actor, 'canceled_at' => now(),
            ]);
            DB::table('workshop_orders')->whereIn('id', $members->pluck('id'))->update([
                'status' => WorkshopOrderStatus::DISPATCH,
                'dispatched_at' => null, 'dispatched_by' => null, 'logestechs_order_id' => null,
            ]);
        });
    }

    public function print(int $id): string
    {
        $waybill = DB::table('workshop_orders')->where('id', $id)->whereNotNull('dispatched_at')->value('logestechs_order_id');
        abort_unless($waybill, 404);
        $result = $this->printLogesTechsAWB([$waybill]);
        $url = $result['url'] ?? '';
        WorkshopStock::check($result['success'] && is_string($url) && filter_var($url, FILTER_VALIDATE_URL)
            && parse_url($url, PHP_URL_SCHEME) === 'https', 'تعذّر جلب رابط البوليصة.');

        return $url;
    }
}
