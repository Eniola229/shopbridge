<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\Setting;
use App\Services\ExchangeRates;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

class FetchExchangeRates extends Command
{
    protected $signature = 'shopbridge:exchange-rates';

    protected $description = 'Fetch today\'s exchange rates; keep the old ones and alert admins if this keeps failing';

    public function handle(ExchangeRates $rates): int
    {
        try {
            $rates->fetch();

            return self::SUCCESS;
        } catch (\Throwable $e) {
            report($e);
            // Count from the first failure too, so a service that never worked is noticed.
            $since = Setting::get('rates.fetched_at') ?? Setting::get('rates.failing_since');
            if (! $since) {
                Setting::set('rates.failing_since', now()->toIso8601String());
            } elseif (Carbon::parse($since)->lte(now()->subHours(48))) {
                foreach (Admin::all() as $admin) {
                    Mail::raw('Exchange rates have not updated since '.$since.'. Prices are still shown using the last saved rates.', fn ($m) => $m->to($admin->email)->subject('Exchange rates are out of date'));
                }
            }

            return self::FAILURE;
        }
    }
}
