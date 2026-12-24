<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\CarRentalLead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerRentalLeadController extends Controller
{
    use ApiResponses;

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:20'],
            'payload' => ['nullable', 'array'],
        ]);

        $lead = CarRentalLead::query()->create([
            'customer_user_id' => $request->user()->id,
            'phone' => $data['phone'] ?? $request->user()->phone,
            'payload' => $data['payload'] ?? [],
            'status' => 'new',
        ]);

        return $this->ok([
            'id' => $lead->public_id,
            'status' => $lead->status,
        ], 201);
    }
}
