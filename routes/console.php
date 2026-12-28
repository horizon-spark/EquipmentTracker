<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

if (config('demo.reset.enabled')) {
    Schedule::command('app:reset-demo --force')
        ->cron((string) config('demo.reset.cron'))
        ->withoutOverlapping();
}
