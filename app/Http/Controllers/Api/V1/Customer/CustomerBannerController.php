<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\PromoBanner;
use Illuminate\Http\JsonResponse;

class CustomerBannerController extends Controller
{
    use ApiResponses;

    public function index(): JsonResponse
    {
        $now = now();
        $rows = PromoBanner::query()
            ->where('status', 'published')
            ->where(function ($q) use ($now) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->orderBy('sort_order')
            ->get()
            ->map(fn (PromoBanner $b) => [
                'id' => $b->id,
                'badge' => $b->badge,
                'title' => $b->title,
                'subtitle' => $b->subtitle,
                'cta_label' => $b->cta_label,
                'asset_path' => $b->asset_path,
                'background_color_hex' => $b->background_color_hex,
            ]);

        return $this->ok($rows);
    }
}
