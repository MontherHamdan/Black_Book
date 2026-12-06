<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Svg;
use App\Models\SvgCategory;
use Illuminate\Http\Request;

class SvgController extends Controller
{
    public function index(Request $request)
    {
        $perPage = $request->input('per_page', 10);
        $svgs = Svg::inDisplayOrder()->paginate($perPage);
        return response()->json($svgs);
    }

    public function getCategoriesWithSvgs()
    {
        $categories = SvgCategory::with(['svgs' => fn ($query) => $query->inDisplayOrder()])->get();

        return response()->json(['success' => true, 'data' => $categories]);
    }
}
