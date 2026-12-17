<?php

namespace App\Traits;

use App\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

trait LogesTechsIntegration
{
    /**
     * Send the order to the delivery company LogesTechs
     */
    public function dispatchOrderToLogesTechs(Order $order, ?Collection $groupOrders = null, ?string $invoiceNumber = null)
    {
        app(\App\Services\GroupPricing::class)->assertDispatchable($order);
        if ($order->isCanceled()) {
            return ['success' => false, 'message' => 'لا يمكن ترحيل طلب ملغى إلى شركة التوصيل.'];
        }
        if ($order->isGroupOrder() && $groupOrders === null) {
            return ['success' => false, 'message' => 'راجع الدفعة وأكّد إرسالها من صفحة إدارة التوصيل.'];
        }
        $invoiceNumber ??= 'ORD-'.$order->id;

        // Load relationships to access the logestechs_id of each area
        if ($order->delivery_target === 'university') {
            if ($order->diploma_id) {
                $order->load(['diploma.governorate', 'diploma.city', 'diploma.area']);
                $governorate = $order->diploma?->governorate;
                $city = $order->diploma?->city;
                $area = $order->diploma?->area;
            } elseif ($order->university_id) {
                $order->load(['university.governorate', 'university.city', 'university.area']);
                $governorate = $order->university?->governorate;
                $city = $order->university?->city;
                $area = $order->university?->area;
            } else {
                $order->load(['governorate', 'city', 'area']);
                $governorate = $order->governorate;
                $city = $order->city;
                $area = $order->area;
            }
        } else {
            $order->load(['governorate', 'city', 'area']);
            $governorate = $order->governorate;
            $city = $order->city;
            $area = $order->area;
        }
        // 2. حساب السعر والكمية بناءً على إذا كان الطلب فردي أو مجموعة
        $cod = (float) ($order->final_price_with_discount ?? $order->final_price ?? 0);
        $quantity = 1;
        $order->loadMissing('bookType');
        $description = trim((string) $order->bookType?->name_ar)
            ?: (trim((string) $order->bookType?->name_en) ?: 'دفتر تخرج');

        // إذا الطلب تابع لمجموعة، نجمع السعر والكمية لكل المجموعة
        if ($groupOrders !== null) {
            $quantity = $groupOrders->count();

            $cod = 0; // نصفر العداد ونجمع أسعار كل زملائه
            foreach ($groupOrders as $gOrder) {
                $cod += (float) ($gOrder->final_price_with_discount ?? $gOrder->final_price ?? 0);
            }
        }

        if (! optional($governorate)->logestechs_id || ! optional($city)->logestechs_id || ! optional($area)->logestechs_id) {
            Log::error('LogesTechs Dispatch Blocked: Missing logestechs_id', [
                'order_id' => $order->id,
                'gov_id' => optional($governorate)->logestechs_id,
                'city_id' => optional($city)->logestechs_id,
                'area_id' => optional($area)->logestechs_id,
            ]);

            return [
                'success' => false,
                'message' => "الطلب #{$order->id}: بيانات التوصيل (المنطقة/المدينة/المحافظة) غير مرتبطة بنظام شركة التوصيل. يرجى تشغيل أمر المزامنة.",
            ];
        }
        return $this->sendLogesTechsPackage($invoiceNumber, $quantity, $cod, $description, [
            'name' => $order->username_ar, 'phone' => $order->delivery_number_one,
            'second' => $order->delivery_number_two ?? '', 'address' => $order->address ?? 'No details',
            'region' => $governorate->logestechs_id, 'city' => $city->logestechs_id, 'village' => $area->logestechs_id,
        ]);
    }

    protected function sendLogesTechsPackage(string $invoiceNumber, int $quantity, float $cod, string $description, array $destination): array
    {
        $url = 'https://apisv2.logestechs.com/api/ship/request/by-email';
        $email = config('services.logestechs.email');
        $password = config('services.logestechs.password');
        $companyId = config('services.logestechs.company_id');
        $payload = [
            'email' => $email,
            'password' => $password,
            'pkgUnitType' => 'METRIC',

            'pkg' => [
                'cod' => round($cod, 2),
                'notes' => '',
                'invoiceNumber' => $invoiceNumber,
                'senderName' => 'BlackBook',
                'businessSenderName' => 'BlackBook',
                'senderPhone' => config('services.logestechs.sender_phone'),
                'senderPhone2' => config('services.logestechs.sender_phone_secondary'),
                'receiverName' => $destination['name'],
                'receiverPhone' => $destination['phone'],
                'receiverPhone2' => $destination['second'],
                'serviceType' => 'STANDARD',
                'shipmentType' => 'COD',
                'quantity' => $quantity, // 🔴 الكمية الديناميكية
                'description' => $description, // 🔴 الوصف
            ],
            'destinationAddress' => [
                'addressLine1' => $destination['address'],
                'regionId' => $destination['region'],
                'cityId' => $destination['city'],
                'villageId' => $destination['village'],
            ],
            'originAddress' => config('services.logestechs.origin_address'),
        ];

        try {
            // 3. Send the request to the delivery company
            $response = Http::timeout(15)->withHeaders([
                'company-id' => $companyId,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])->post($url, $payload);

            // 4. Handle the response
            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            // In case the request failed (wrong data or from their side)
            $errorBody = $response->body();
            $errorData = json_decode($errorBody, true);

            // الشحنة موجودة مسبقاً (timeout سبق حفظ الـ ID) — نجلبها
            if ($response->status() === 403 && str_contains(json_encode($errorData ?? $errorBody, JSON_UNESCAPED_UNICODE), 'موجود مسبقا')) {
                $searchResponse = Http::timeout(15)->withHeaders([
                    'company-id' => $companyId,
                    'Accept' => 'application/json',
                ])->get("https://apisv2.logestechs.com/api/guests/{$companyId}/packages", [
                    'reference_number' => $invoiceNumber,
                    'email' => $email,
                    'password' => $password,
                ]);

                if ($searchResponse->successful()) {
                    $packages = $searchResponse->json();
                    $matches = collect($packages['data'] ?? $packages)->filter(fn ($item) => is_array($item));
                    $existing = $matches->first(fn ($item) => ($item['invoiceNumber'] ?? $item['reference_number'] ?? null) === $invoiceNumber);
                    if (! $existing && $matches->count() === 1 && ! isset($matches->first()['invoiceNumber']) && ! isset($matches->first()['reference_number'])) {
                        $existing = $matches->first();
                    }
                    $existingId = $existing['id'] ?? null;

                    if ($existingId) {
                        return ['success' => true, 'data' => ['id' => $existingId]];
                    }
                }

                // الـ search API مش شغال أو الـ endpoint مختلف — نعيد الـ ID من الـ error body لو موجود
                $existingId = $errorData['id'] ?? $errorData['package_id'] ?? null;
                if ($existingId) {
                    return ['success' => true, 'data' => ['id' => $existingId]];
                }
            }
            Log::error('LogesTechs Integration Failed', ['status' => $response->status(), 'invoice' => $invoiceNumber]);

            return [
                'success' => false,
                'message' => 'Failed to dispatch the order to the delivery company. Please check the data.',
            ];

        } catch (\Exception $e) {
            Log::error('LogesTechs Connection Error', ['invoice' => $invoiceNumber]);

            return [
                'success' => false,
                'message' => 'تعذر الاتصال بشركة التوصيل.',
            ];
        }
    }

    /**
     * طباعة بوليصات الشحن (AWBs)
     */
    public function printLogesTechsAWB(array $logestechsIds)
    {
        $companyId = config('services.logestechs.company_id');
        $url = "https://apisv2.logestechs.com/api/guests/{$companyId}/packages/pdf";

        try {
            $response = Http::withHeaders([
                'company-id' => $companyId,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])->post($url, ['ids' => $logestechsIds]);

            if ($response->successful()) {
                // الـ API بيرجع url بصيغة JSON
                return ['success' => true, 'url' => $response->json('url')];
            }

            Log::error('LogesTechs Print AWB Failed: '.$response->body());

            return ['success' => false, 'message' => 'فشل طباعة بوليصات الشحن من المصدر.'];

        } catch (\Exception $e) {
            Log::error('LogesTechs Print AWB Error: '.$e->getMessage());

            return ['success' => false, 'message' => 'خطأ في الاتصال بخوادم شركة التوصيل.'];
        }
    }

    /**
     * إلغاء بوليصة الشحن من شركة التوصيل
     */
    public function cancelLogesTechsShipment($logestechsOrderId)
    {
        $companyId = config('services.logestechs.company_id');
        $email = config('services.logestechs.email');
        $password = config('services.logestechs.password');

        $logestechsOrderId = rawurlencode((string) $logestechsOrderId);
        $url = "https://apisv2.logestechs.com/api/guests/{$companyId}/packages/{$logestechsOrderId}/cancel";

        try {
            $response = Http::withHeaders([
                'company-id' => $companyId,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])->put($url, [
                'email' => $email,
                'password' => $password,
            ]);

            if ($response->successful()) {
                return ['success' => true];
            }

            Log::error('LogesTechs Cancel Shipment Failed', ['status' => $response->status()]);

            return ['success' => false, 'message' => 'فشل إلغاء الشحنة من نظام شركة التوصيل.'];

        } catch (\Exception $e) {
            Log::error('LogesTechs Cancel Shipment Error: '.$e->getMessage());

            return ['success' => false, 'message' => 'خطأ في الاتصال بخوادم شركة التوصيل.'];
        }
    }
}
