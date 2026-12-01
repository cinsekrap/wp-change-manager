<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * The host runs a single `schedule:run` cron, so anything not registered in
 * routes/console.php never runs — however its setting reads in the admin.
 */
class ScheduledJobsTest extends TestCase
{
    private function scheduledCommands(): array
    {
        return collect(app(Schedule::class)->events())
            ->map(fn ($event) => (string) $event->command)
            ->all();
    }

    public function test_every_recurring_command_is_scheduled(): void
    {
        $scheduled = implode("\n", $this->scheduledCommands());

        foreach (['requests:chase', 'requests:notify-sla-breach', 'requests:notify-scheduled-today', 'uploads:clean', 'uploads:purge-completed', 'backups:prune', 'sites:health-check'] as $command) {
            $this->assertStringContainsString($command, $scheduled, "{$command} is not scheduled, so it never runs");
        }
    }

    public function test_the_notifications_page_no_longer_asks_for_a_separate_cron(): void
    {
        $this->loginAsAdmin();

        $this->get(route('admin.settings.notifications'))
            ->assertSuccessful()
            ->assertSee('Notifications and SLA')
            ->assertSee('Runs automatically every hour')
            ->assertDontSee('php artisan requests:chase');
    }

    public function test_the_email_log_is_in_the_system_menu(): void
    {
        $this->loginAsAdmin();

        $html = $this->get(route('admin.dashboard'))->assertSuccessful()->getContent();

        $this->assertStringContainsString(route('admin.settings.email-log'), $html);
        $this->assertStringContainsString('Email log', $html);
    }
}
