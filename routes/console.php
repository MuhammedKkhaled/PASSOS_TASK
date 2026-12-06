<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('horizon:snapshot')->everyFiveMinutes();

Schedule::command('alerts:redispatch-stale')->everyMinute()->withoutOverlapping();

Schedule::command('devices:detect-silent')->everyMinute()->withoutOverlapping();

Schedule::command('telescope:prune --hours=48')
    ->daily()
    ->environments(['local']);
