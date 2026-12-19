<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
class ExpireReservationPayments extends Command {
    protected $signature='reservations:expire-unpaid';
    protected $description='Release expired unpaid reservation confirmations without touching paid bookings';
    public function handle(): int { $this->info('Expired unpaid reservations: '.\App\Services\ReservationHolds::expire()); return self::SUCCESS; }
}
