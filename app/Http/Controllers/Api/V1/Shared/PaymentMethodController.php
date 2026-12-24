<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;

class PaymentMethodController extends Controller
{
    public function index(): JsonResponse
    {
        $setting = Setting::query()->find('payment.cash_enabled');
        $cashEnabled = (bool) ($setting?->value_json['enabled'] ?? true);

        $methods = [
            ['code' => 'mada', 'capture_code' => 'mada', 'label_ar' => 'مدى', 'label_en' => 'Mada', 'enabled' => true, 'stub' => true],
            ['code' => 'apple_pay', 'capture_code' => 'applePay', 'label_ar' => 'Apple Pay', 'label_en' => 'Apple Pay', 'enabled' => true, 'stub' => true],
            ['code' => 'wallet', 'capture_code' => 'wallet', 'label_ar' => 'المحفظة', 'label_en' => 'Wallet', 'enabled' => true, 'stub' => true],
            ['code' => 'cash', 'capture_code' => 'cash', 'label_ar' => 'الدفع كاش عند الاستلام', 'label_en' => 'Cash on Delivery', 'enabled' => $cashEnabled, 'stub' => false],
        ];

        $availableMethods = array_values(array_filter($methods, fn (array $m) => $m['enabled']));

        return response()->json([
            'cash_enabled' => $cashEnabled,
            'available_methods' => $availableMethods,
            'methods' => $methods,
        ]);
    }
}
