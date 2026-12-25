<?php

namespace App\Console\Commands;

use App\Mail\BillingMail;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendBillingReminders extends Command
{
    protected $signature = 'shopbridge:billing-reminders';

    protected $description = 'Email trial-ending and renewal reminders';

    public function handle(): int
    {
        $due = [['trialing', 'trial_ends_at', [3, 1], 'Your free trial is ending'], ['active', 'current_period_end', [7, 1], 'Your subscription renews soon']];
        foreach ($due as [$status, $column, $days, $subject]) {
            foreach ($days as $day) {
                $rows = Subscription::where('status', $status)->where('cancel_at_period_end', false)
                    ->whereBetween($column, [now()->addDays($day)->startOfDay(), now()->addDays($day)->endOfDay()])->get();
                foreach ($rows as $sub) {
                    // The key includes the date, so each period gets its own reminder exactly once.
                    $key = $column.':'.$day.':'.$sub->$column->format('Ymd');
                    if (DB::table('billing_notices')->insertOrIgnore(['subscription_id' => $sub->id, 'notice' => $key]) && $user = User::find($sub->user_id)) {
                        $body = $status === 'trialing'
                            ? 'Your trial ends on '.$sub->$column->format('j F Y').'. Your saved card will then be charged. You can cancel on the Billing page.'
                            : 'Your subscription renews on '.$sub->$column->format('j F Y').' and your saved card will be charged.';
                        Mail::to($user->email)->queue(new BillingMail($user->name, $subject, $body));
                    }
                }
            }
        }

        return self::SUCCESS;
    }
}
