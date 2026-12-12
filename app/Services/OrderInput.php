<?php

namespace App\Services;

use App\Models\DiscountCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderInput
{
    private const DELIVERY_RULES = [
        'delivery_number_one' => 'required|string|max:20',
        'delivery_number_two' => 'nullable|string|max:20',
        'delivery_target' => 'required|in:home,university',
        'governorate_id' => 'required_if:delivery_target,home|nullable|exists:governorates,id',
        'city_id' => 'required_if:delivery_target,home|nullable|exists:cities,id',
        'area_id' => 'required_if:delivery_target,home|nullable|exists:areas,id',
        'delivery_university_id' => 'required_if:delivery_target,university|nullable|exists:universities,id',
    ];

    public function groupDelivery(DiscountCode $code): array
    {
        $target = $code->deliveryTarget();
        $home = $target === 'home';
        $delivery = [
            'delivery_number_one' => $code->user_phone_number,
            'delivery_number_two' => filled($code->delivery_number_two) ? $code->delivery_number_two : null,
            'delivery_target' => $target,
            'governorate_id' => $home ? $code->governorate_id : null,
            'city_id' => $home ? $code->city_id : null,
            'area_id' => $home ? $code->area_id : null,
            'delivery_university_id' => $target === 'university' ? $code->university_id : null,
        ];
        $validator = Validator::make($delivery, self::DELIVERY_RULES);
        if ($validator->fails()) {
            throw ValidationException::withMessages([
                'discount_code_id' => 'معلومات التوصيل لكود المجموعة غير مكتملة. تواصل معنا لإكمالها.',
            ]);
        }

        return $validator->validated();
    }

    public function validate(Request $request, bool $validateDelivery = true): array
    {
        $validator = Validator::make($request->all(), [
            'customer_password' => 'nullable|string|max:255',
            'submission_key' => 'nullable|uuid',
            'user_gender' => 'required|in:male,female,group',
            'discount_code_id' => 'nullable|exists:discount_codes,id',
            'book_type_id' => 'required|exists:book_types,id',
            'book_color_id' => 'nullable|exists:book_type_colors,id',

            // تصميم
            'book_design_id' => 'nullable|exists:book_designs,id',
            'custom_design_image_id' => 'nullable|array',
            'custom_design_image_id.*' => 'exists:user_images,id',

            'front_image_id' => 'nullable|exists:user_images,id',
            'book_decorations_id' => 'nullable|exists:book_decorations,id',
            'decoration_note' => 'nullable|string|max:255',
            'custom_decoration_upload_id' => 'nullable|uuid|exists:custom_design_uploads,id|prohibits:book_decorations_id',
            'custom_gift_upload_id' => ['nullable', 'uuid', 'exists:custom_design_uploads,id', Rule::prohibitedIf($request->input('gift_type') !== 'custom')],
            'design_upload_token' => 'nullable|uuid',

            'back_image_ids' => 'nullable|array',
            'back_image_ids.*' => 'exists:user_images,id',

            'user_type' => 'required|in:university,diploma',
            'username_ar' => 'required|string|max:255',
            'username_en' => 'required|string|max:255',

            'svg_id' => 'nullable|exists:svgs,id',
            'svg_title' => 'nullable|string|max:255',
            'note' => 'nullable|string',
            'product_answer' => 'nullable|string|max:1000',
            'product_question' => 'nullable|string|max:500',
            'user_phone_number' => 'required|string|max:20',
            'is_sponge' => 'required|boolean',
            'pages_number' => 'required|integer',

            // 🔥 تصحيح 1: تعديل الاسم ليطابق الداتابيس و Postman
            'additional_image_id' => 'nullable|array',
            'additional_image_id.*' => 'exists:user_images,id',
            'additional_images_placement' => 'nullable|string|in:distributed,beginning',

            // 🔥 تصحيح 2: تعديل الاسم والنوع (مفرد وليس مصفوفة لأنه BigInt)
            'transparent_printing_id' => 'nullable|exists:user_images,id',

            ...($validateDelivery ? self::DELIVERY_RULES : []),

            'final_price' => 'nullable|numeric|min:0',
            'final_price_with_discount' => 'nullable|numeric|min:0',


            'gift_type' => 'required|in:default,custom,none',
            'gift_title' => ['nullable', 'string', Rule::requiredIf($request->input('gift_type') === 'custom' && ! $request->filled('custom_gift_upload_id'))],
            'is_with_additives' => 'nullable|boolean',

            'university_id' => 'required_if:user_type,university|prohibited_if:user_type,diploma|exists:universities,id',
            'university_major_id' => 'required_if:user_type,university|prohibited_if:user_type,diploma|exists:majors,id',

            'diploma_id' => 'required_if:user_type,diploma|prohibited_if:user_type,university|exists:diplomas,id',
            'diploma_major_id' => 'required_if:user_type,diploma|prohibited_if:user_type,university|exists:diploma_majors,id',
        ], [
            'svg_title.max' => 'عبارة الدفتر لازم تكون :max حرف أو أقل.',
            'governorate_id.required_if' => 'The governorate is required when delivery target is home.',
            'city_id.required_if' => 'The city is required when delivery target is home.',
            'area_id.required_if' => 'The area is required when delivery target is home.',
            'delivery_university_id.required_if' => 'The delivery university is required when delivery target is university.',
        ]);

        $validator->after(function ($validator) use ($request) {
            $bookDesignId = $request->input('book_design_id');

            $customDesignImageIds = $request->input('custom_design_image_id', []);
            if (is_null($customDesignImageIds)) {
                $customDesignImageIds = [];
            }

            // المرفوض الوحيد
            if (empty($bookDesignId) && empty($customDesignImageIds)) {
                $msg = 'You must choose a ready-made design (book_design_id) or upload custom design images (custom_design_image_id). Both cannot be empty.';
                $validator->errors()->add('book_design_id', $msg);
                $validator->errors()->add('custom_design_image_id', $msg);
            }

            // منطق university / diploma + majors
            $userType = $request->input('user_type');

            if ($userType === 'university') {
                $universityId = $request->input('university_id');
                $universityMajorId = $request->input('university_major_id');

                if ($universityId && $universityMajorId) {
                    $exists = DB::table('majors')
                        ->where('id', $universityMajorId)
                        ->where('university_id', $universityId)
                        ->exists();

                    if (! $exists) {
                        $validator->errors()->add(
                            'university_major_id',
                            'The specialisation is not specific to a particular university.'
                        );
                    }
                }
            }

            if ($userType === 'diploma') {
                $diplomaId = $request->input('diploma_id');
                $diplomaMajorId = $request->input('diploma_major_id');

                if ($diplomaId && $diplomaMajorId) {
                    $exists = DB::table('diploma_majors')
                        ->where('id', $diplomaMajorId)
                        ->where('diploma_id', $diplomaId)
                        ->exists();

                    if (! $exists) {
                        $validator->errors()->add(
                            'diploma_major_id',
                            'The specialisation does not follow the specific diploma programme.'
                        );
                    }
                }
            }
        });

        $validator->validate();

        $data = $validator->validated();
        $product = \App\Models\BookType::findOrFail($data['book_type_id']);
        $answer = trim($data['product_answer'] ?? '');
        if ($product->question_enabled) {
            if (($data['product_question'] ?? null) !== $product->question_text) {
                throw \Illuminate\Validation\ValidationException::withMessages(['product_answer' => 'تم تحديث سؤال المنتج، يرجى إعادة اختيار المنتج والإجابة عن السؤال الحالي.']);
            }
            if ($product->question_required && $answer === '') {
                throw \Illuminate\Validation\ValidationException::withMessages(['product_answer' => 'يرجى الإجابة عن سؤال المنتج.']);
            }
            $data['product_question'] = $product->question_text;
            $data['product_answer'] = $answer !== '' ? $answer : null;
        } else {
            $data['product_question'] = null;
            $data['product_answer'] = null;
        }


        $data['book_design_id'] = $data['book_design_id'] ?? null;
        $data['custom_design_image_id'] = $data['custom_design_image_id'] ?? [];

        if (! array_key_exists('book_design_id', $data)) {
            $data['book_design_id'] = null;
        }
        if ($data['gift_type'] !== 'custom') {
            $data['gift_title'] = null;
        }

        return $data;
    }
}
