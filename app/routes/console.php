<?php

use Illuminate\Support\Facades\Schedule;

// Run by the "scheduler" container (php artisan schedule:work).
Schedule::command('shifts:remind')->everyMinute()->withoutOverlapping();
Schedule::command('shifts:complete')->everyTenMinutes()->withoutOverlapping();
