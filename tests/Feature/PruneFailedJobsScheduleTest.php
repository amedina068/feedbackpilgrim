<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class PruneFailedJobsScheduleTest extends TestCase
{
    public function test_failed_jobs_older_than_30_days_are_pruned_every_day(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains((string) $event->command, 'queue:prune-failed'));

        $this->assertNotNull($event);
        $this->assertStringEndsWith('queue:prune-failed --hours=720', $event->command);
        $this->assertSame('0 7 * * *', $event->expression);
        $this->assertSame('UTC', $event->timezone);
    }
}
