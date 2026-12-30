<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('settings')) {
            $existing = DB::table('settings')->where('key', 'tax.enabled')->first();
            $payload = json_encode(['value' => true]);
            if ($existing) {
                DB::table('settings')->where('key', 'tax.enabled')->update([
                    'value_json' => $payload,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('settings')->insert([
                    'key' => 'tax.enabled',
                    'group' => 'finance',
                    'label_ar' => 'تفعيل الضريبة (VAT)',
                    'label_en' => 'Enable VAT',
                    'value_json' => $payload,
                    'is_secret' => false,
                    'updated_at' => now(),
                ]);
            }

            if (! DB::table('settings')->where('key', 'tax.rate_percent')->exists()) {
                DB::table('settings')->insert([
                    'key' => 'tax.rate_percent',
                    'group' => 'finance',
                    'label_ar' => 'نسبة الضريبة (%)',
                    'label_en' => 'VAT Rate (%)',
                    'value_json' => json_encode(['value' => 15]),
                    'is_secret' => false,
                    'updated_at' => now(),
                ]);
            }
        }

        if (! Schema::hasTable('orders')) {
            return;
        }

        DB::table('orders')
            ->where('tax_sar', 0)
            ->where('delivery_fee_sar', '>', 0)
            ->where('total_paid_sar', 0)
            ->where(function ($query) {
                $query->whereNull('payment_status')->orWhere('payment_status', 'unpaid');
            })
            ->orderBy('id')
            ->get(['id', 'delivery_fee_sar'])
            ->each(function ($order) {
                DB::table('orders')->where('id', $order->id)->update([
                    'tax_sar' => round(((float) $order->delivery_fee_sar) * 0.15, 2),
                ]);
            });
    }

    public function down(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'tax.enabled')->update([
                'value_json' => json_encode(['value' => false]),
                'updated_at' => now(),
            ]);
        }
    }
};
