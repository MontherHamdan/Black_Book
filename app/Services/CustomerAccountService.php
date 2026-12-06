<?php

namespace App\Services;

use App\Models\Customer;
use App\Support\CustomerPhone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CustomerAccountService
{
    public function current(): ?Customer
    {
        $user = Auth::guard('customer')->user();

        return $user instanceof Customer ? $user : null;
    }

    // Called inside the order transaction; the customer lock serializes retries.
    public function forCheckout(Request $request, array $data): Customer
    {
        $identity = $request->hasAny(['customer_name', 'customer_phone'])
            ? $request->validate([
                'customer_name' => 'required|string|max:255',
                'customer_phone' => 'required|string|max:30',
            ], [
                'customer_name.required' => 'أدخل اسم العميل.',
                'customer_name.max' => 'اسم العميل يجب ألا يزيد عن 255 حرفاً.',
                'customer_phone.required' => 'أدخل رقم هاتف العميل.',
                'customer_phone.max' => 'أدخل رقم هاتف أردني صحيح.',
            ])
            : [];
        $signedIn = $this->current();
        $phone = isset($identity['customer_phone'])
            ? CustomerPhone::normalize($identity['customer_phone'], 'customer_phone')
            : ($signedIn?->phone ?? CustomerPhone::normalize($data['user_phone_number']));
        if ($signedIn && $signedIn->phone === $phone) {
            return Customer::whereKey($signedIn->id)->lockForUpdate()->firstOrFail();
        }

        $customer = Customer::firstOrCreate(['phone' => $phone], [
            'name' => $identity['customer_name'] ?? $data['username_ar'], 'password' => Hash::make($phone),
        ]);
        $customer = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
        $password = $request->input('customer_password');
        if ($password === null && $customer->password_changed_at === null) {
            $password = $phone;
        }
        if (! is_string($password) || ! Hash::check($password, $customer->password)) {
            throw ValidationException::withMessages(['customer_password' => 'هذا الرقم له حساب. أدخل كلمة السر الحالية لتأكيد الطلب.']);
        }

        return $customer;
    }

    public function token(Customer $customer): string
    {
        return $customer->createToken('customer', ['customer'], now()->addDays(30))->plainTextToken;
    }
}
