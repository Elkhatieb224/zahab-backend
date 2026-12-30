<?php

namespace App\Services\Invoices;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Order;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\NotificationService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InvoiceService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @param  list<array{title:string,amount_sar:float|int|string}>  $lines
     */
    public function submit(Order $order, array $lines): Invoice
    {
        if ($lines === []) {
            throw new InvalidArgumentException('Invoice requires at least one line');
        }

        if (in_array($order->status, ['cancelled', 'delivered'], true)) {
            throw new InvalidArgumentException('Order is not open for invoicing');
        }

        $invoice = DB::transaction(function () use ($order, $lines) {
            $invoice = Invoice::query()->firstOrNew(['order_id' => $order->id]);
            if ($invoice->exists && $invoice->status === 'approved') {
                throw new InvalidArgumentException('Approved invoice cannot be replaced');
            }

            $invoice->status = 'pending_customer';
            $invoice->submitted_at = now();
            $invoice->subtotal_sar = 0;
            $invoice->save();

            $invoice->lines()->delete();
            $subtotal = 0;
            foreach (array_values($lines) as $index => $line) {
                $amount = (float) $line['amount_sar'];
                $subtotal += $amount;
                InvoiceLine::query()->create([
                    'invoice_id' => $invoice->id,
                    'title' => $line['title'],
                    'amount_sar' => $amount,
                    'sort_order' => $index,
                ]);
            }

            $invoice->update(['subtotal_sar' => $subtotal]);

            // Keep purchases strictly separated from delivery_fee_sar / price_sar
            $order->update([
                'purchases_amount_sar' => round($subtotal, 2),
                'reconciliation_status' => 'pending',
            ]);

            return $invoice->fresh('lines');
        });

        $this->notifyCustomer($order->fresh() ?? $order, $invoice);

        return $invoice;
    }

    private function notifyCustomer(Order $order, Invoice $invoice): void
    {
        $order->loadMissing('customer');
        $customer = $order->customer;
        if (! $customer) {
            return;
        }

        $number = strtoupper(substr((string) $order->public_id, -6));
        $amount = number_format((float) $invoice->subtotal_sar, 2, '.', '');
        $this->notifications->notifyUser(
            $customer,
            'فاتورة جديدة',
            "أرسل المندوب فاتورة مشتريات بقيمة {$amount} ر.س للطلب #{$number}. راجعها للمتابعة.",
            'invoices',
            ['order_id' => (string) $order->public_id],
        );
    }

    public function decide(Order $order, string $decision, ?int $adminId = null): Invoice
    {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw new InvalidArgumentException('Invalid decision');
        }

        $invoice = Invoice::query()->where('order_id', $order->id)->firstOrFail();
        if ($invoice->status !== 'pending_customer') {
            throw new InvalidArgumentException('Invoice is not awaiting decision');
        }

        return DB::transaction(function () use ($order, $invoice, $decision, $adminId) {
            $invoice->fill([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'decided_at' => now(),
            ])->save();

            if ($decision === 'approve') {
                $order->update([
                    'purchases_amount_sar' => (float) $invoice->subtotal_sar,
                    'reconciliation_status' => 'pending',
                ]);
            }

            $this->audit->log(
                action: 'invoice.'.$decision,
                entityType: 'invoice',
                entityId: (string) $invoice->id,
                after: ['subtotal_sar' => (string) $invoice->subtotal_sar, 'status' => $invoice->status],
                actorAdminId: $adminId,
            );

            return $invoice->refresh();
        });
    }
}
