<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('tickets:work-hours')->everyMinute()->withoutOverlapping(5);
Schedule::command('sla:check')->everyMinute();
Schedule::command('booking:schedule-check')->everyMinute();
Schedule::command('reminder:booking')->dailyAt('07:00');
Schedule::command('reminder:pending')->dailyAt('08:30');
Schedule::command('reminder:csat')->dailyAt('09:00');
Schedule::command('tickets:auto-solve')->hourly();
Schedule::command('pulse:check --once')->everyMinute();
Schedule::command('ai:briefing --period=daily')->weekdays()->at('08:05')->withoutOverlapping(10);
Schedule::command('ai:briefing --period=weekly')->weeklyOn(1, '08:15')->withoutOverlapping(10);
Schedule::command('publications:sync-external')->hourly()->withoutOverlapping(15);
