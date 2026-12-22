<?php

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/**
 * Shared hosting (cPanel) sering menonaktifkan `proc_open`, sehingga `Schedule::command(...)`
 * gagal di Symfony Process. Helper ini menjalankan command di proses PHP yang sama via
 * `Artisan::call(...)` sekaligus menjaga kompatibilitas `withoutOverlapping()` & `schedule:list`.
 *
 * @param  array<string, mixed>  $parameters
 */
$scheduleInProcess = static function (string $name, string $command, array $parameters = []): CallbackEvent {
    return Schedule::call(static fn (): bool => Artisan::call($command, $parameters) === 0)->name($name);
};

$scheduleInProcess('tickets:work-hours', 'tickets:work-hours')
    ->everyMinute()
    ->withoutOverlapping(5);
$scheduleInProcess('sla:check', 'sla:check')->everyMinute();
$scheduleInProcess('booking:schedule-check', 'booking:schedule-check')->everyMinute();
$scheduleInProcess('reminder:booking', 'reminder:booking')->dailyAt('07:00');
$scheduleInProcess('reminder:pending', 'reminder:pending')->dailyAt('08:30');
$scheduleInProcess('reminder:csat', 'reminder:csat')->dailyAt('09:00');
$scheduleInProcess('tickets:auto-solve', 'tickets:auto-solve')->hourly();
$scheduleInProcess('pulse:check --once', 'pulse:check', ['--once' => true])
    ->everyMinute()
    ->when(static fn (): bool => (bool) config('pulse.enabled'));
$scheduleInProcess('ai:briefing --period=daily', 'ai:briefing', ['--period' => 'daily'])
    ->weekdays()
    ->at('08:05')
    ->withoutOverlapping(10);
$scheduleInProcess('ai:briefing --period=weekly', 'ai:briefing', ['--period' => 'weekly'])
    ->weeklyOn(1, '08:15')
    ->withoutOverlapping(10);
$scheduleInProcess('publications:sync-external', 'publications:sync-external')
    ->hourly()
    ->withoutOverlapping(15);
$scheduleInProcess('cleaning:mark-missed', 'cleaning:mark-missed')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10);
$scheduleInProcess('cleaning:prune-photos --days=90', 'cleaning:prune-photos', ['--days' => 90])
    ->dailyAt('02:30')
    ->withoutOverlapping(15);
