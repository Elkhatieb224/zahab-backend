<?php

use Database\Seeders\PricingSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new PricingSeeder)->run();
    }

    public function down(): void
    {
        // The default rule stays editable from the control panel.
    }
};
