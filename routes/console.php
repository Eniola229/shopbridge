<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::command('shopbridge:clean-uploads')->hourly();
Schedule::command('shopbridge:exchange-rates')->daily();
Schedule::command('shopbridge:billing-reminders')->daily();
Schedule::command('shopbridge:tracking')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('shopbridge:reconcile-subscriptions')->hourly()->withoutOverlapping();
Schedule::command('shopbridge:poll-x')->everyMinute()->withoutOverlapping();
Schedule::command('shopbridge:channel-tokens')->daily();
