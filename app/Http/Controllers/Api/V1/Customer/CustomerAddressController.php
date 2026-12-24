<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Address;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerAddressController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $rows = Address::query()
            ->where('customer_user_id', $request->user()->id)
            ->orderByDesc('is_default')
            ->latest('id')
            ->get()
            ->map(fn (Address $a) => $this->present($a));

        return $this->ok($rows);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        if (! empty($data['is_default'])) {
            Address::query()->where('customer_user_id', $request->user()->id)->update(['is_default' => false]);
        }

        $address = Address::query()->create([
            'customer_user_id' => $request->user()->id,
            ...$data,
        ]);

        return $this->ok($this->present($address), 201);
    }

    public function update(Request $request, Address $address): JsonResponse
    {
        if ((int) $address->customer_user_id !== (int) $request->user()->id) {
            return $this->error('forbidden', 'Not your address', 403);
        }

        $data = $this->validated($request, false);
        if (! empty($data['is_default'])) {
            Address::query()->where('customer_user_id', $request->user()->id)->update(['is_default' => false]);
        }
        $address->fill($data)->save();

        return $this->ok($this->present($address->refresh()));
    }

    public function destroy(Request $request, Address $address): JsonResponse
    {
        if ((int) $address->customer_user_id !== (int) $request->user()->id) {
            return $this->error('forbidden', 'Not your address', 403);
        }

        $address->delete();

        return $this->ok(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating = true): array
    {
        return $request->validate([
            'label' => [$creating ? 'required' : 'sometimes', 'string', 'max:80'],
            'details' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'is_default' => ['nullable', 'boolean'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Address $address): array
    {
        return [
            'id' => $address->id,
            'label' => $address->label,
            'details' => $address->details,
            'is_default' => (bool) $address->is_default,
            'lat' => $address->lat !== null ? (float) $address->lat : null,
            'lng' => $address->lng !== null ? (float) $address->lng : null,
        ];
    }
}
