<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            // How many bookings of this service may overlap in one time
            // batch (admin-controlled per service; workers are not modelled).
            $table->unsignedInteger('slot_capacity')->default(1)->after('duration_minutes');
        });

        Schema::table('bookings', function (Blueprint $table) {
            // Full end datetime so long services (12 hours, 1 day+) block
            // capacity correctly across midnight. end_time stays for display.
            $table->dateTime('ends_at')->nullable()->after('end_time')->index();
        });

        DB::table('bookings')
            ->select(['id', 'booking_date', 'start_time', 'duration_minutes'])
            ->orderBy('id')
            ->chunkById(200, function ($bookings) {
                foreach ($bookings as $booking) {
                    $endsAt = Carbon::parse($booking->booking_date.' '.$booking->start_time)
                        ->addMinutes(max(0, (int) $booking->duration_minutes));

                    DB::table('bookings')->where('id', $booking->id)
                        ->update(['ends_at' => $endsAt->toDateTimeString()]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('ends_at');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('slot_capacity');
        });
    }
};
