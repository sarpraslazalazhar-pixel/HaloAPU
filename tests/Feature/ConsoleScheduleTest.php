<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsoleScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_scheduled_tasks_run_in_process_without_proc_open(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $events = collect($schedule->events());

        $expectedNames = [
            'tickets:work-hours',
            'sla:check',
            'booking:schedule-check',
            'reminder:booking',
            'reminder:pending',
            'reminder:csat',
            'tickets:auto-solve',
            'pulse:check --once',
            'ai:briefing --period=daily',
            'ai:briefing --period=weekly',
            'publications:sync-external',
            'cleaning:mark-missed',
            'cleaning:prune-photos --days=90',
        ];

        $this->assertCount(count($expectedNames), $events);

        $actualNames = [];
        $mutexNames = [];

        foreach ($events as $event) {
            $this->assertInstanceOf(
                CallbackEvent::class,
                $event,
                'Scheduled tasks must use Schedule::call() so cPanel hosts without proc_open can execute schedule:run.'
            );

            $name = $event->getSummaryForDisplay();
            $actualNames[] = $name;

            if ($event->withoutOverlapping) {
                $this->assertNotEmpty($event->description);
                $mutex = $event->mutexName();
                $this->assertNotContains($mutex, $mutexNames);
                $mutexNames[] = $mutex;
            }
        }

        foreach ($expectedNames as $expected) {
            $this->assertContains($expected, $actualNames);
        }

        $this->artisan('schedule:list')->assertSuccessful();
    }

    public function test_schedule_run_executes_every_minute_tasks_in_process(): void
    {
        config(['pulse.enabled' => false]);

        $this->artisan('schedule:run')->assertSuccessful();
    }
}
