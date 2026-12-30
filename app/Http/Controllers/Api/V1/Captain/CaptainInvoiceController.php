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

    public function show(Request $request, Order $order): JsonResponse
    {
        if (! $order->isHeldBy((int) $request->user()->id)) {
            return $this->error('forbidden', 'Not your assignment', 403);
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

    public function store(Request $request, Order $order, InvoiceService $invoices): JsonResponse
    {
        if (! $order->isHeldBy((int) $request->user()->id)) {
            return $this->error('forbidden', 'Not your assignment', 403);
        }

        if ($order->assignment->status === 'queued') {
            return $this->error('order_queued', 'هذا الطلب قادم، أكمل طلبك الحالي أولًا', 422);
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
