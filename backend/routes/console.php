<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Recordatorios de firma/INE al cliente y avisos internos de vencimiento.
// Necesita el cron de Hostinger: `php artisan schedule:run` cada minuto (DEPLOY-HOSTINGER.md §8).
Schedule::command('cometax:recordatorios')->dailyAt('10:00')->timezone('America/Mexico_City');
