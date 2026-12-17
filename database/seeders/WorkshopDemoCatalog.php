<?php

namespace Database\Seeders;

use App\Models\DiscountCode;
use App\Models\Plan;
use App\Models\University;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Only used inside WorkshopDemoSeeder's local transaction. Keys are carrier village IDs, not database IDs. */
final class WorkshopDemoCatalog
{
    private const CAMPUSES = [
        6254 => 'الجامعة الأردنية',
        6185 => 'جامعة البتراء',
        6217 => 'جامعة الإسراء',
        6218 => 'جامعة الزيتونة الأردنية',
        40090 => 'جامعة الشرق الأوسط',
        583034 => 'جامعة جرش',
        6442 => 'الجامعة الألمانية الأردنية',
    ];

    private array $campuses = [];

    private function location(int $village): array
    {
        $row = DB::table('areas as a')->join('cities as c', 'a.city_id', 'c.id')
            ->join('governorates as g', 'c.governorate_id', 'g.id')
            ->where('a.logestechs_id', $village)
            ->where('a.is_active', true)->where('c.is_active', true)->where('g.is_active', true)
            ->where('g.logestechs_id', '>', 0)->where('c.logestechs_id', '>', 0)
            ->first(['g.id as governorate_id', 'c.id as city_id', 'a.id as area_id']);
        if (! $row) {
            throw new RuntimeException("العنوان التجريبي $village غير متاح في دليل التوصيل. راجع تفعيل المنطقة والمدينة والمحافظة.");
        }

        return (array) $row;
    }

    public function home(int $village, string $details): array
    {
        return ['delivery_target' => 'home', 'address' => $details] + $this->location($village);
    }

    public function campus(int $village): array
    {
        return ['delivery_target' => 'university', 'institution_type' => 'university', 'institution_id' => $this->campuses[$village]];
    }

    private function universities(): void
    {
        foreach (self::CAMPUSES as $village => $name) {
            $ids = $this->location($village);
            $university = University::lockForUpdate()->firstOrNew(['name' => $name]);
            if (! $university->exists || ! ($university->area_id || $university->city_id || $university->governorate_id)) {
                $governorate = DB::table('governorates')->where('id', $ids['governorate_id'])->value('name_ar');
                $university->fill($ids + ['governorate_name' => $governorate])->save();
                if ($university->wasRecentlyCreated) {
                    foreach (['هندسة البرمجيات', 'إدارة الأعمال'] as $major) {
                        $university->majors()->create(['name' => $major]);
                    }
                }
            }
            $this->campuses[$village] = $university->id;
        }
    }

    private function plans(): void
    {
        // Never introduce a new shared pricing ladder over a notebook installation's flat plans.
        if (Plan::exists() || DiscountCode::where('is_group', true)->exists()) {
            return;
        }
        foreach ([[2, 2, 1], [3, 5, 3], [6, null, 5]] as [$min, $max, $discount]) {
            $title = $max === null ? $min.' فأكثر' : ($max === $min ? $min : $min.'–'.$max);
            Plan::create(['title' => 'دفعة التخرج · '.$title.' (تجريبي)', 'discount_price' => $discount,
                'min_orders' => $min, 'max_orders' => $max, 'person_number' => $min]);
        }
    }

    private function code(string $key, string $label, array $attributes): DiscountCode
    {
        if (DiscountCode::whereRaw('UPPER(discount_code) = ?', [$key])->lockForUpdate()->exists()) {
            throw new RuntimeException("الكود $key مستخدم مسبقًا. لم تتغيّر بياناته.");
        }
        $code = new DiscountCode(['discount_code' => $key, 'code_name' => $label.' (تجريبي)', 'is_active' => true] + $attributes);
        $code->is_workshop_demo = true;
        $code->save();

        return $code;
    }

    public function create(): array
    {
        $this->universities();
        $this->plans();
        $default = Plan::orderBy('id')->firstOrFail();
        $codes = [];
        foreach ([
            ['JU26', 'سما · دفعة الأردنية', 3, '0000000201', ['university_id' => $this->campuses[6254]]],
            ['PETRA26', 'عمر · دفعة البتراء', 3, '0000000202', ['university_id' => $this->campuses[6185]]],
            ['HOME26', 'بيان · تسليم منزلي في خلدا', 6, '0000000203', $this->location(6209)],
        ] as [$key, $name, $expected, $phone, $destination]) {
            $codes[$key] = $this->code($key, $name, $destination + [
                'is_group' => true, 'user_phone_number' => $phone, 'expected_order_count' => $expected,
                'plan_id' => (Plan::groupPlanFor($expected, $default) ?? $default)->id,
            ]);
        }
        $codes['GRAD10'] = $this->code('GRAD10', 'خصم التخرج ١٠٪', ['discount_type' => 'percentage', 'discount_value' => 10]);
        $codes['SAVE2'] = $this->code('SAVE2', 'خصم دينارين', ['discount_type' => 'byJd', 'discount_value' => 2]);

        return $codes;
    }
}
