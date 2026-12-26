<?php

namespace Tests\Feature;

use App\Jobs\SendEmailJob;
use App\Livewire\Settings;
use App\Models\Setting;
use App\Support\QueueWorkers;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QueueWorkersTest extends TestCase
{
    use RefreshDatabase;

    private function cores(int $cores, int $max = 8): void
    {
        config(['mailroute.queue_cores' => $cores, 'mailroute.queue_max_workers' => $max]);
    }

    public function test_cgroup_cpu_quota_is_read_as_whole_cores(): void
    {
        $this->assertNull(QueueWorkers::parseCpuMax('max 100000'), 'no limit');
        $this->assertSame(2, QueueWorkers::parseCpuMax('200000 100000'));
        $this->assertSame(2, QueueWorkers::parseCpuMax("150000 100000\n"), 'a partial core rounds up');
        $this->assertSame(1, QueueWorkers::parseCpuMax('50000 100000'));
        $this->assertNull(QueueWorkers::parseCpuMax('-1 100000'), 'cgroup v1 uses -1 for no limit');
        $this->assertNull(QueueWorkers::parseCpuMax('garbage'));
        $this->assertNull(QueueWorkers::parseCpuMax(''));
    }

    public function test_cpuset_lists_are_counted(): void
    {
        $this->assertSame(7, QueueWorkers::countCpuList('0-3,8,10-11'));
        $this->assertSame(1, QueueWorkers::countCpuList("0\n"));
        $this->assertSame(40, QueueWorkers::countCpuList('0-39'));
        $this->assertSame(0, QueueWorkers::countCpuList(''));
        $this->assertSame(0, QueueWorkers::countCpuList('3-1'));
    }

    public function test_detection_returns_at_least_one_core_without_an_override(): void
    {
        config(['mailroute.queue_cores' => 0]);

        $this->assertGreaterThanOrEqual(1, QueueWorkers::cores());
    }

    public function test_auto_follows_the_cores_up_to_the_cap(): void
    {
        $this->cores(40);
        $this->assertSame(8, QueueWorkers::auto());

        $this->cores(4);
        $this->assertSame(4, QueueWorkers::auto());

        $this->cores(1);
        $this->assertSame(1, QueueWorkers::auto());

        $this->cores(64, max: 100);
        $this->assertSame(QueueWorkers::HARD_MAX, QueueWorkers::auto(), 'the cap itself is limited');

        $this->cores(16, max: 0);
        $this->assertSame(1, QueueWorkers::auto(), 'a zero cap still leaves one worker');
    }

    public function test_the_default_is_auto(): void
    {
        $this->cores(40);

        $this->assertSame('auto', QueueWorkers::mode());
        $this->assertNull(QueueWorkers::manual());
        $this->assertSame(8, QueueWorkers::desired());
    }

    public function test_a_manual_number_wins_over_auto(): void
    {
        $this->cores(40);

        Setting::put('queue_workers', 3);
        $this->assertSame('manual', QueueWorkers::mode());
        $this->assertSame(3, QueueWorkers::desired());

        Setting::put('queue_workers', '5');
        $this->assertSame(5, QueueWorkers::desired(), 'a number stored as text still counts');

        Setting::put('queue_workers', 999);
        $this->assertSame(QueueWorkers::HARD_MAX, QueueWorkers::desired(), 'clamped to the hard maximum');
    }

    public function test_unusable_values_fall_back_to_auto(): void
    {
        $this->cores(6);

        foreach (['auto', 0, -2, 'abc', null, ''] as $value) {
            Setting::put('queue_workers', $value);
            $this->assertSame('auto', QueueWorkers::mode(), 'value '.json_encode($value));
            $this->assertSame(6, QueueWorkers::desired());
        }
    }

    public function test_the_scheduler_gets_one_background_event_per_worker(): void
    {
        $this->cores(40);
        Setting::put('queue_workers', 3);
        $schedule = new Schedule;

        QueueWorkers::register($schedule);

        $events = $schedule->events();
        $this->assertCount(3, $events);
        foreach ($events as $i => $event) {
            $this->assertStringContainsString('queue:work', $event->command);
            $this->assertStringContainsString('--name=mailroute-'.($i + 1), $event->command);
            $this->assertStringContainsString('--max-time=60', $event->command, 'lives a full minute so the next worker takes over without a gap');
            $this->assertSame('* * * * *', $event->expression);
            $this->assertTrue($event->runInBackground);
            $this->assertFalse($event->withoutOverlapping, 'no overlap lock: it was never released reliably');
        }
        $this->assertCount(3, array_unique(array_map(fn ($e) => $e->command, $events)), 'each worker has its own name');
    }

    public function test_auto_registers_as_many_workers_as_cores_allow(): void
    {
        $this->cores(40);
        $schedule = new Schedule;

        QueueWorkers::register($schedule);

        $this->assertCount(8, $schedule->events());
    }

    public function test_workers_are_only_scheduled_while_the_scheduler_runs(): void
    {
        $argv = $_SERVER['argv'] ?? null;

        try {
            $_SERVER['argv'] = ['artisan', 'migrate'];
            $this->assertFalse(QueueWorkers::scheduling());

            foreach (['schedule:run', 'schedule:work', 'schedule:list', 'schedule:finish'] as $command) {
                $_SERVER['argv'] = ['artisan', $command];
                $this->assertTrue(QueueWorkers::scheduling(), $command);
            }
        } finally {
            $_SERVER['argv'] = $argv;
        }
    }

    public function test_the_queue_does_not_hand_out_a_job_that_is_still_being_sent(): void
    {
        // SendEmailJob may run for up to 120 seconds; the reservation must outlast that.
        $this->assertGreaterThan((new SendEmailJob('x'))->timeout, config('queue.connections.database.retry_after'));
    }

    public function test_settings_page_saves_a_manual_worker_count(): void
    {
        $this->actingAs($this->owner());
        $this->cores(40);

        Livewire::test(Settings::class)
            ->assertSet('queue_mode', 'auto')
            ->assertSee('This server has 40 cores, so auto runs 8.')
            ->set('queue_mode', 'manual')
            ->set('queue_workers_manual', 4)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(4, Setting::get('queue_workers'));
        $this->assertSame(4, QueueWorkers::desired());

        Livewire::test(Settings::class)->assertSet('queue_mode', 'manual')->assertSet('queue_workers_manual', 4)->assertSee('4 workers now');
    }

    public function test_settings_page_can_go_back_to_auto(): void
    {
        $this->actingAs($this->owner());
        $this->cores(40);
        Setting::put('queue_workers', 4);

        Livewire::test(Settings::class)->set('queue_mode', 'auto')->call('save')->assertHasNoErrors();

        $this->assertSame('auto', Setting::get('queue_workers'));
        $this->assertSame(8, QueueWorkers::desired());
    }

    public function test_settings_page_rejects_unusable_worker_counts(): void
    {
        $this->actingAs($this->owner());

        foreach ([0, -1, QueueWorkers::HARD_MAX + 1] as $bad) {
            Livewire::test(Settings::class)->set('queue_mode', 'manual')->set('queue_workers_manual', $bad)->call('save')->assertHasErrors(['queue_workers_manual']);
        }
        Livewire::test(Settings::class)->set('queue_mode', 'turbo')->call('save')->assertHasErrors(['queue_mode']);

        $this->assertNull(Setting::get('queue_workers'));
    }

    public function test_settings_page_says_when_the_setting_is_not_used(): void
    {
        $this->actingAs($this->owner());

        config(['mailroute.queue_via_scheduler' => false]);
        Livewire::test(Settings::class)->assertSee('your own process manager');

        config(['mailroute.queue_via_scheduler' => true]);
        Livewire::test(Settings::class)->assertDontSee('your own process manager');
    }

    public function test_only_users_who_manage_settings_can_change_it(): void
    {
        $this->actingAs($this->userWithRole('Viewer'));

        $this->get('/dashboard/settings')->assertForbidden();
    }
}
