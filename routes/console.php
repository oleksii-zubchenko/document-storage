<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('documents:delete-expired')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('outbox:publish')
    ->everyMinute()
    ->withoutOverlapping();