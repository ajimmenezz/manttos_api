<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Retención de la Auditoría: conservar solo los últimos 90 días.
Schedule::command('activity:prune')->dailyAt('03:15');

// Misma retención para la bitácora de errores de la app móvil.
Schedule::command('app-errors:prune')->dailyAt('03:20');

// Almacenamiento: confirma contra Google Drive las subidas que el cliente no cerró.
Schedule::command('storage:reconcile')->everyFifteenMinutes()->withoutOverlapping();

// Fallas masivas de CLSS: agrupa las ráfagas del mismo panel y lazo en una sola incidencia (apagado por omisión
// en la integración; si está apagado, el comando no hace nada).
Schedule::command('clss:fallas-masivas')->everyFifteenMinutes()->withoutOverlapping();
