<?php

use App\Services\Dispatch\DispatchSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Geographic dispatch, one active and one queued order per captain, and a single current location.
 *
 * Only adds columns and tables. Old rows in order_locations stay as history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('captains', function (Blueprint $table) {
            $table->decimal('last_lat', 10, 7)->nullable();
            $table->decimal('last_lng', 10, 7)->nullable();
            $table->timestamp('last_location_at', 3)->nullable();
            $table->index(['kyc_status', 'presence', 'vehicle_class', 'last_lat', 'last_lng'], 'captains_dispatch_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('cancel_note', 500)->nullable()->after('cancel_reason');
            $table->unsignedBigInteger('cancelled_by_user_id')->nullable()->after('cancelled_by_actor');
        });

        Schema::create('order_search_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('attempt_no');
            // Equals order_id while searching and null afterwards: one open attempt per order.
            $table->unsignedBigInteger('open_order_id')->nullable()->unique();
            $table->string('status', 16)->default('searching'); // searching | accepted | expired | cancelled
            $table->string('end_reason', 64)->nullable();
            $table->decimal('center_lat', 10, 7)->nullable();
            $table->decimal('center_lng', 10, 7)->nullable();
            // Settings at the start of the attempt, so an admin change does not alter a running search.
            $table->unsignedInteger('initial_radius_km');
            $table->unsignedInteger('max_radius_km');
            $table->unsignedInteger('radius_step_km');
            $table->unsignedInteger('stage_seconds');
            $table->boolean('expansion_enabled');
            $table->unsignedInteger('current_radius_km');
            $table->unsignedInteger('stage')->default(0);
            $table->timestamp('started_at', 3);
            $table->timestamp('next_stage_at', 3)->nullable();
            $table->timestamp('expires_at', 3)->nullable();
            $table->timestamp('ended_at', 3)->nullable();
            $table->timestamps(3);

            $table->unique(['order_id', 'attempt_no']);
            $table->index(['status', 'expires_at']);
            $table->index(['status', 'next_stage_at']);
            $table->index(['status', 'center_lat', 'center_lng'], 'search_attempts_center_idx');
        });

        Schema::create('order_search_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained('order_search_attempts')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('stage');
            $table->decimal('distance_km', 8, 2)->nullable();
            $table->string('channel', 16); // push: sent by the search, list: found by opening the app
            $table->string('status', 16)->default('sent'); // sent | offered
            $table->unsignedBigInteger('notification_id')->nullable();
            $table->timestamps(3);

            $table->unique(['attempt_id', 'captain_user_id']);
            $table->index(['captain_user_id', 'created_at']);
            $table->index('order_id');
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->foreignId('search_attempt_id')->nullable()->after('order_id')->constrained('order_search_attempts')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('closed_reason', 48)->nullable()->after('status');
            $table->timestamp('closed_at', 3)->nullable()->after('closed_reason');
        });

        Schema::table('assignments', function (Blueprint $table) {
            // "active:{captain}" or "queued:{captain}": the database itself refuses a second one.
            $table->string('slot_key', 40)->nullable()->unique()->after('status');
            $table->timestamp('activated_at', 3)->nullable()->after('assigned_at');
        });

        Schema::table('order_locations', function (Blueprint $table) {
            // 1 for the assigned captain's position, null for archived rows.
            $table->boolean('is_current')->nullable()->after('captain_user_id');
            $table->unique(['order_id', 'is_current'], 'order_locations_current_unique');
        });

        Schema::create('order_trip_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('captain_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('kind', 16); // start | end | handover
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->timestamp('recorded_at', 3);
            $table->timestamp('created_at', 3);

            $table->index(['order_id', 'kind']);
        });

        Schema::create('order_realtime_states', function (Blueprint $table) {
            $table->foreignId('order_id')->primary()->constrained('orders')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedBigInteger('version')->default(0);
            $table->unsignedBigInteger('published_version')->default(0);
            $table->json('published_json')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps(3);

            $table->index('updated_at');
        });

        $this->backfill();
        DispatchSettings::install();
    }

    public function down(): void
    {
        Schema::dropIfExists('order_realtime_states');
        Schema::dropIfExists('order_trip_points');

        Schema::table('order_locations', function (Blueprint $table) {
            // MySQL needs an index for the foreign key while the unique one is dropped; (order_id, recorded_at) serves it.
            $table->dropUnique('order_locations_current_unique');
            $table->dropColumn('is_current');
        });
        Schema::table('assignments', function (Blueprint $table) {
            $table->dropUnique(['slot_key']);
            $table->dropColumn(['slot_key', 'activated_at']);
        });
        Schema::table('offers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('search_attempt_id');
            $table->dropColumn(['closed_reason', 'closed_at']);
        });

        Schema::dropIfExists('order_search_recipients');
        Schema::dropIfExists('order_search_attempts');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['cancel_note', 'cancelled_by_user_id']);
        });
        Schema::table('captains', function (Blueprint $table) {
            $table->dropIndex('captains_dispatch_idx');
            $table->dropColumn(['last_lat', 'last_lng', 'last_location_at']);
        });
    }

    private function backfill(): void
    {
        // Being on a trip is now read from the assignments, so presence only keeps the captain's own choice.
        DB::table('captains')->where('presence', 'on_trip')->update(['presence' => 'online']);

        foreach (['delivered' => 'completed', 'completed' => 'completed', 'cancelled' => 'cancelled'] as $orderStatus => $assignmentStatus) {
            DB::table('assignments')
                ->where('status', 'active')
                ->whereIn('order_id', DB::table('orders')->where('status', $orderStatus)->select('id'))
                ->update(['status' => $assignmentStatus]);
        }

        // Captains who already had several open orders keep them; only the newest one takes the slot.
        $newest = DB::table('assignments')->where('status', 'active')
            ->groupBy('captain_user_id')->selectRaw('MAX(id) as id, captain_user_id')->get();
        foreach ($newest as $row) {
            DB::table('assignments')->where('id', $row->id)->update(['slot_key' => 'active:'.$row->captain_user_id]);
        }

        DB::table('assignments')->where('status', 'active')->orderBy('id')->each(function (object $assignment): void {
            $locationId = DB::table('order_locations')
                ->where('order_id', $assignment->order_id)
                ->where('captain_user_id', $assignment->captain_user_id)
                ->orderByDesc('recorded_at')->orderByDesc('id')->value('id');
            if ($locationId) {
                DB::table('order_locations')->where('id', $locationId)->update(['is_current' => 1]);
            }
        });
    }
};
