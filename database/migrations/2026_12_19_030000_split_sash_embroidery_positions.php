<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            // Upgrade the original sash template in place. Keep option IDs, prices, stock and orders intact.
            $sash = DB::table('products')->where('demo_key', 'sash')->where('wear_kind', 'sash')->lockForUpdate()->first();
            if (! $sash) {
                return;
            }
            $groups = DB::table('product_option_groups')->where('product_id', $sash->id);
            $type = (clone $groups)->where('name', 'نوع الوشاح')->value('id');
            $royal = DB::table('product_option_values')->where('product_option_group_id', $type)->where('name', 'ملكي')->value('id');
            $questions = DB::table('product_detailed_questions')->where('product_id', $sash->id);
            $existing = (clone $questions)->orderBy('position')->get();
            if (! $royal || $existing->pluck('prompt')->all() !== ['من اليمين', 'من الشمال', 'بالعرض', 'من الخلف', 'صورة أو شعار للوشاح']) {
                return;
            }

            $groups->where('display', 'swatch')->where('name', 'لون التطريز والشراشيب')->update(['name' => 'لون الأطراف والكتابة']);
            foreach (['يمين بالطول', 'يسار بالطول', 'يمين بالعرض', 'من الخلف'] as $i => $prompt) {
                (clone $questions)->where('id', $existing[$i]->id)->update([
                    'prompt' => $prompt, 'is_placement' => true, 'position' => $i === 3 ? 5 : $i + 1,
                    'show_when_value_id' => $i === 3 ? $royal : null,
                ]);
            }
            (clone $questions)->where('id', $existing[4]->id)->update(['position' => 6]);
            $questions->insert(['product_id' => $sash->id, 'position' => 4, 'prompt' => 'يسار بالعرض',
                'answer_type' => 'text', 'is_required' => false, 'is_placement' => true, 'suggestions' => "SE\nCS\nIT"]);
        });
    }

    public function down(): void
    {
        // Catalog content is now editable and referenced by orders. Keep it on rollback.
    }
};
