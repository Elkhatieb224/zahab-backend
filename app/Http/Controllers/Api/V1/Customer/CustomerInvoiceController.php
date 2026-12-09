<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Invoices\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerInvoiceController extends Controller
{
    use ApiResponses;

    public function show(Request $request, Order $order): JsonResponse
    {
        if ($request->user()->id !== $order->customer_user_id) {
            return $this->error('forbidden', 'Not your order', 403);
        }

        $invoice = $order->invoice()->with('lines')->first();
        if (! $invoice) {
            return $this->error('not_found', 'Invoice not found', 404);
        }

        return $this->ok([
            'status' => $invoice->status,
            'subtotal_sar' => number_format((float) $invoice->subtotal_sar, 2, '.', ''),
            'currency' => 'SAR',
            'lines' => $invoice->lines->map(fn ($line) => [
                'title' => $line->title,
                'amount_sar' => number_format((float) $line->amount_sar, 2, '.', ''),
            ]),
        ]);
    }

    public function decide(Request $request, Order $order, InvoiceService $invoices): JsonResponse
    {
        if ($request->user()->id !== $order->customer_user_id) {
            return $this->error('forbidden', 'Not your order', 403);
        }

        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
        ]);

        try {
            $invoice = $invoices->decide($order, $data['decision']);
        } catch (\Throwable $e) {
            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok(['status' => $invoice->status]);
    }
}
