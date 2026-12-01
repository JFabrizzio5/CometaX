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

// Latido: deja la hora en cada minuto que corre el programador. El panel lo usa para avisar
// si el cron de hPanel no está funcionando (sin cron no salen los recordatorios).
Illuminate\Support\Facades\Schedule::call(fn () => Illuminate\Support\Facades\Storage::disk('local')->put('programador/latido.txt', now()->toIso8601String()))
    ->everyMinute()->name('latido-del-programador');
