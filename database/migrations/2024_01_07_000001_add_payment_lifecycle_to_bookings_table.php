<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            // When an unpaid online booking stops holding its slot.
            $table->timestamp('payment_expires_at')->nullable()->after('razorpay_payment_id');
            $table->timestamp('paid_at')->nullable()->after('payment_expires_at');
            $table->string('razorpay_refund_id')->nullable()->after('paid_at');
            // Razorpay refund lifecycle: pending | processed | failed.
            $table->string('refund_status')->nullable()->after('razorpay_refund_id');
            $table->decimal('refund_amount', 10, 2)->nullable()->after('refund_status');
            $table->timestamp('refunded_at')->nullable()->after('refund_amount');

            $table->index('razorpay_order_id');
            $table->index('razorpay_payment_id');
            $table->index(['payment_method', 'payment_status', 'payment_expires_at'], 'bookings_payment_expiry_index');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['razorpay_order_id']);
            $table->dropIndex(['razorpay_payment_id']);
            $table->dropIndex('bookings_payment_expiry_index');
            $table->dropColumn([
                'payment_expires_at',
                'paid_at',
                'razorpay_refund_id',
                'refund_status',
                'refund_amount',
                'refunded_at',
            ]);
        });
    }
};
