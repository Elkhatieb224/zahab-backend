<?php

use App\Services\Pricing\ExtraPlaceFee;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('extra_places_fee_sar', 12, 2)->default(0)->after('delivery_fee_sar');
        });

        $fee = new ExtraPlaceFee;
        DB::table('orders')
            ->where('service_type', 'storeOrder')
            ->orderBy('id')
            ->each(function ($order) use ($fee) {
                $payload = json_decode((string) $order->payload, true);
                DB::table('orders')->where('id', $order->id)->update([
                    'extra_places_fee_sar' => $fee->forPayload(is_array($payload) ? $payload : null),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('extra_places_fee_sar');
        });
    }
};
