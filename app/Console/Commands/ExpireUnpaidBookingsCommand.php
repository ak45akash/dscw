<?php

namespace App\Console\Commands;

use App\Services\BookingService;
use Illuminate\Console\Command;

class ExpireUnpaidBookingsCommand extends Command
{
    protected $signature = 'bookings:expire-unpaid-payments';

    protected $description = 'Cancel online bookings whose payment hold expired, releasing their slots';

    public function handle(BookingService $bookings): int
    {
        $expired = $bookings->expireUnpaidBookings();

        $this->info("Expired unpaid online bookings: {$expired}.");

        return self::SUCCESS;
    }
}
