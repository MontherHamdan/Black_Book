<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InventorySashes\Product;
use App\Models\InventorySashes\ProductQuestion;
use Illuminate\Http\JsonResponse;

class SashProductQuestionsController extends Controller
{
    public function __invoke(int $product): JsonResponse
    {
        $product = Product::where('is_active', true)->findOrFail($product, ['id']);
        $questions = $product->questions()->get(['id', 'prompt']);

        return response()->json([
            'data' => $questions->map(fn (ProductQuestion $question) => [
                'id' => $question->id,
                'prompt' => $question->prompt,
                'type' => 'text',
                'required' => true,
            ]),
        ]);
    }
}
