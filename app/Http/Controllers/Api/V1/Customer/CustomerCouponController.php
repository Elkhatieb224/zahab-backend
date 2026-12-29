<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\CouponUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerCouponController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->actor_type !== 'customer') {
            return $this->error('forbidden', 'Customer required', 403);
        }

        $coupons = Coupon::query()
            ->where('active', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderBy('ends_at')
            ->get()
            ->filter(function (Coupon $coupon) use ($user) {
                if ($coupon->max_uses !== null && (int) $coupon->used_count >= (int) $coupon->max_uses) {
                    return false;
                }
                if ($coupon->max_uses_per_customer !== null) {
                    $used = CouponUsage::query()
                        ->where('coupon_id', $coupon->id)
                        ->where('customer_user_id', $user->id)
                        ->count();
                    if ($used >= (int) $coupon->max_uses_per_customer) {
                        return false;
                    }
                }

                $targets = $coupon->target_user_ids_json;
                if (! is_array($targets) || $targets === []) {
                    return true;
                }

                return in_array($user->id, $targets, false) || in_array((string) $user->id, $targets, true);
            })
            ->values()
            ->map(fn (Coupon $coupon) => [
                'code' => $coupon->code,
                'name_ar' => $coupon->name_ar ?: $coupon->code,
                'discount_type' => $coupon->discount_type,
                'discount_value' => number_format((float) $coupon->discount_value, 2, '.', ''),
                'max_discount_sar' => $coupon->max_discount_sar !== null ? number_format((float) $coupon->max_discount_sar, 2, '.', '') : null,
                'min_order_sar' => number_format((float) $coupon->min_order_sar, 2, '.', ''),
                'ends_at' => optional($coupon->ends_at)?->toIso8601String(),
            ]);

        return $this->ok($coupons);
    }
}
