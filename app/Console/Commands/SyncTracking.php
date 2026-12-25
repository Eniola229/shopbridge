<?php

namespace App\Console\Commands;

use App\Models\Shipment;
use App\Services\Shipping\Tracking;
use Illuminate\Console\Command;

class SyncTracking extends Command
{
    protected $signature = 'shopbridge:tracking';

    protected $description = 'Read the latest state of open shipments from the carriers';

    public function handle(Tracking $tracking): int
    {
        // Oldest checked first, so a large backlog is shared fairly between runs.
        $open = Shipment::whereNotNull('provider_ref')->whereIn('status', ['booked', 'in_transit'])->orderBy('updated_at')->limit(100)->get();
        foreach ($open as $shipment) {
            try {
                $tracking->refresh($shipment);
                $shipment->touch();
            } catch (\Throwable $e) {
                report($e); // one bad shipment must not stop the others
                $shipment->touch();
            }
        }

        return self::SUCCESS;
    }
}
