<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PlanController extends Controller
{
    public function index()
    {
        // Ladder order (2, 3–10, 11+ ...) so the storefront shows plans in the order they apply.
        $plans = Plan::orderByRaw('min_orders is null')->orderBy('min_orders')->orderBy('id')->get();
        return response()->json(['success' => true, 'data' => $plans], 200);
    }



    public function show($id)
    {
        $plan = Plan::find($id);

        if (!$plan) {
            return response()->json(['success' => false, 'message' => 'Plan not found.'], 404);
        }

        return response()->json(['success' => true, 'data' => $plan], 200);
    }





}