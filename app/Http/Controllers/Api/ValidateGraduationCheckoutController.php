<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ValidateGraduationCheckoutController extends Controller
{
    /** Check the delivery selection against the current directory, without creating an order. */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate($this->rules($request), $this->messages());

        return response()->json(['valid' => true]);
    }

    public function rules(Request $request): array
    {
        $active = fn (string $table) => Rule::exists($table, 'id')
            ->where('is_active', true)->whereNotNull('logestechs_id');
        $home = ['exclude_unless:delivery_target,home', 'bail', 'required', 'integer'];
        $campus = ['exclude_unless:delivery_target,university', 'bail', 'required'];

        return [
            'full_name' => ['required', 'string', 'min:2', 'max:150'],
            'phone' => ['required', 'string', 'regex:/^\+(?:9627\d{8}|(?!962)[1-9]\d{7,14})$/D'],
            'email' => ['nullable', 'email', 'max:254'],
            'payment_method' => ['required', 'in:card,cod'],
            'delivery_target' => ['required', 'in:home,university'],
            'governorate_id' => [...$home, $active('governorates')],
            'city_id' => [...$home, $active('cities')->where('governorate_id', $request->integer('governorate_id'))],
            'area_id' => [...$home, $active('areas')->where('city_id', $request->integer('city_id'))],
            'institution_type' => [...$campus, 'in:university,college'],
            'institution_id' => [...$campus, 'integer', Rule::exists(
                $request->input('institution_type') === 'college' ? 'diplomas' : 'universities', 'id',
            )],
        ];
    }

    public function messages(): array
    {
        return [
            'full_name.*' => 'أدخل اسمك الكامل.',
            'phone.*' => 'تأكد من رقم الجوال.',
            'email.*' => 'تأكد من البريد الإلكتروني.',
            'governorate_id.*' => 'اختر محافظة متاحة للتوصيل.',
            'city_id.*' => 'اختر مدينة تابعة للمحافظة.',
            'area_id.*' => 'اختر حيًا تابعًا للمدينة.',
            'institution_id.*' => 'اختر الجامعة أو الكلية.',
        ];
    }
}
