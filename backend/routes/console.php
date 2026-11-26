<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// V1.2 — Présence technique des agents : expiration et relance des affectations
\Illuminate\Support\Facades\Schedule::command('dgtt:presence:expirer')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();
