<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BookDecoration;

class BookDecorationController extends Controller
{
    public function index()
    {
        $bookDecorations = BookDecoration::inDisplayOrder()->get();

        return response()->json(['status' => 'success', 'data' => $bookDecorations]);
    }
}
