<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            // Per-service slot hold override in minutes; null = global
            // booking setting (admin Booking Rules, default 5).
            $table->unsignedSmallInteger('payment_hold_minutes')->nullable()->after('duration_minutes');
            // Advance due online to confirm the slot:
            // full | percent (of total) | fixed (flat ₹). Default full
            // preserves the previous pay-everything-online behaviour.
            $table->string('advance_type')->default('full')->after('payment_hold_minutes');
            $table->decimal('advance_value', 10, 2)->nullable()->after('advance_type');
            // Per-service discount, applied before any coupon:
            // none | percent | fixed (flat ₹ off the service price).
            $table->string('discount_type')->default('none')->after('advance_value');
            $table->decimal('discount_value', 10, 2)->nullable()->after('discount_type');
        });

        Schema::table('bookings', function (Blueprint $table) {
            // Service-discount portion of the price reduction (discount_amount
            // remains the coupon portion).
            $table->decimal('service_discount_amount', 10, 2)->default(0)->after('discount_amount');
            // Advance that must be paid online for this booking (snapshot of
            // the service rule at booking time; 0 for legacy/pay-at-location).
            $table->decimal('advance_amount', 10, 2)->default(0)->after('service_discount_amount');
            // Actually collected online so far, and what remains to settle
            // at the location.
            $table->decimal('amount_paid', 10, 2)->default(0)->after('advance_amount');
            $table->decimal('balance_due', 10, 2)->default(0)->after('amount_paid');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn([
                'payment_hold_minutes',
                'advance_type',
                'advance_value',
                'discount_type',
                'discount_value',
            ]);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn([
                'service_discount_amount',
                'advance_amount',
                'amount_paid',
                'balance_due',
            ]);
        });
    }
};
