<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::command('shopbridge:clean-uploads')->hourly();
Schedule::command('shopbridge:exchange-rates')->daily();
Schedule::command('shopbridge:billing-reminders')->daily();
Schedule::command('shopbridge:tracking')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('shopbridge:reconcile-subscriptions')->hourly()->withoutOverlapping();
Schedule::command('shopbridge:zernio-health')->hourly()->withoutOverlapping();
Schedule::command('shopbridge:zernio-recover')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('shopbridge:ai-sweep')->everyThirtyMinutes()->withoutOverlapping();

Schedule::command('shopbridge:shop-tasks')->hourly()->withoutOverlapping();

// Stage 8: automations, campaigns, newsletters, broadcasts and reminders.
Schedule::command('shopbridge:growth')->everyMinute()->withoutOverlapping();
Schedule::command('shopbridge:engage')->hourly()->withoutOverlapping();
