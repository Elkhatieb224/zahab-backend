<?php

namespace App\Http\Controllers\Api\V1\Captain;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Invoices\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaptainInvoiceController extends Controller
{
    use ApiResponses;

    public function store(Request $request, Order $order, InvoiceService $invoices): JsonResponse
    {
        $assignment = $order->assignment;
        if (! $assignment || $assignment->captain_user_id !== $request->user()->id) {
            return $this->error('forbidden', 'Not your assignment', 403);
        }

        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.title' => ['required', 'string', 'max:180'],
            'lines.*.amount_sar' => ['required', 'numeric', 'min:0'],
        ]);

        try {
            $invoice = $invoices->submit($order, $data['lines']);
        } catch (\Throwable $e) {
            return $this->error('invoice_failed', $e->getMessage(), 422);
        }

        return $this->ok([
            'status' => $invoice->status,
            'subtotal_sar' => number_format((float) $invoice->subtotal_sar, 2, '.', ''),
        ], 201);
    }
}
