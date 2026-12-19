<?php

namespace Tests\Feature;

use App\Models\Order;
use Tests\Support\CustomDesignTestSchema;
use Tests\TestCase;

class OrderDecorationNoteTest extends TestCase
{
    use CustomDesignTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDesignTestSchema();
    }

    private function orderPayload(array $extra = []): array
    {
        return array_merge([
            'user_gender' => 'female',
            'book_type_id' => 1,
            'book_design_id' => 1,
            'user_type' => 'university',
            'username_ar' => 'ليان',
            'username_en' => 'Layan',
            'user_phone_number' => '0790000000',
            'is_sponge' => false,
            'pages_number' => 150,
            'delivery_number_one' => '0790000000',
            'delivery_target' => 'university',
            'university_id' => 1,
            'university_major_id' => 1,
            'delivery_university_id' => 1,
            'gift_type' => 'none',
        ], $extra);
    }

    public function test_decoration_note_is_nullable_and_persists_string(): void
    {
        $this->postJson('/api/v1/orders', $this->orderPayload([
            'decoration_note' => 'زخرفة باللون الذهبي',
        ]))
            ->assertCreated()
            ->assertJsonPath('order.decoration_note', 'زخرفة باللون الذهبي');

        $this->postJson('/api/v1/orders', $this->orderPayload([
            'decoration_note' => null,
        ]))
            ->assertCreated()
            ->assertJsonPath('order.decoration_note', null);

        $this->postJson('/api/v1/orders', $this->orderPayload())
            ->assertCreated()
            ->assertJsonPath('order.decoration_note', null);

        $this->assertSame(3, Order::count());
        $this->assertSame('زخرفة باللون الذهبي', Order::findOrFail(1)->decoration_note);
        $this->assertNull(Order::findOrFail(2)->decoration_note);
        $this->assertNull(Order::findOrFail(3)->decoration_note);
    }

    public function test_checkout_saves_a_long_multiline_decoration_note_without_truncation(): void
    {
        $note = str_repeat("زخرفة وردية على الأطراف 🎓\n", 2000).'آخر الملاحظة';
        $response = $this->postJson('/api/v1/orders', $this->orderPayload(['decoration_note' => $note]))
            ->assertCreated()
            ->assertJsonPath('order.decoration_note', $note);

        $this->assertSame($note, Order::findOrFail($response->json('order.id'))->decoration_note);
    }

    public function test_decoration_note_rejects_non_string_values(): void
    {
        $this->postJson('/api/v1/orders', $this->orderPayload([
            'decoration_note' => ['invalid'],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('decoration_note');

        $this->assertSame(0, Order::count());
    }

    public function test_decoration_note_migration_preserves_existing_text_and_blocks_lossy_rollback(): void
    {
        $migration = require database_path('migrations/2026_12_19_020000_expand_orders_decoration_note.php');
        $migration->down();
        $note = str_repeat('ز', 255);
        $order = Order::create(['decoration_note' => $note]);
        $migration->up();
        $this->assertSame($note, $order->fresh()->decoration_note);

        $order->update(['decoration_note' => $note.'ة']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot shorten decoration_note');
        $migration->down();
    }
}
