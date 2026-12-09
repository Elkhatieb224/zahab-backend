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
            ['code' => 'mada', 'label_ar' => 'مدى', 'label_en' => 'Mada', 'enabled' => true],
            ['code' => 'apple_pay', 'label_ar' => 'Apple Pay', 'label_en' => 'Apple Pay', 'enabled' => true],
            ['code' => 'wallet', 'label_ar' => 'المحفظة', 'label_en' => 'Wallet', 'enabled' => true],
            ['code' => 'cash', 'label_ar' => 'الدفع كاش عند الاستلام', 'label_en' => 'Cash on Delivery', 'enabled' => $cashEnabled],
        ];

        $availableMethods = array_values(array_filter($methods, fn (array $m) => $m['enabled']));

        return response()->json([
            'cash_enabled' => $cashEnabled,
            'available_methods' => $availableMethods,
            'methods' => $methods,
        ]);
    }
}
