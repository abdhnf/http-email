<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Console\Scheduling\Schedule;
use Throwable;

/**
 * How many queue workers the scheduler starts each minute (shared hosting, MAILROUTE_QUEUE_VIA_SCHEDULER=true).
 *
 * "Auto" (the default) follows the CPU cores the app may use, capped at MAILROUTE_QUEUE_MAX_WORKERS so a
 * big machine does not fill a shared account with idle processes. An admin can instead pick a fixed number
 * in Settings. Sending mail mostly waits on the network, so one worker per core is plenty.
 */
class QueueWorkers
{
    public const HARD_MAX = 32;

    private static ?int $detected = null;

    /** CPU cores this app may use: MAILROUTE_QUEUE_CORES when set, else what the machine and its limits report. */
    public static function cores(): int
    {
        $override = (int) config('mailroute.queue_cores');
        if ($override > 0) {
            return $override;
        }

        return self::$detected ??= self::detect();
    }

    public static function maxAuto(): int
    {
        return max(1, min((int) config('mailroute.queue_max_workers'), self::HARD_MAX));
    }

    /** What "auto" means on this machine. */
    public static function auto(): int
    {
        return max(1, min(self::cores(), self::maxAuto()));
    }

    /** The fixed number chosen in Settings, or null while it is on auto (or holds something unusable). */
    public static function manual(): ?int
    {
        $value = Setting::get('queue_workers');

        return is_numeric($value) && (int) $value >= 1 ? min((int) $value, self::HARD_MAX) : null;
    }

    public static function mode(): string
    {
        return self::manual() === null ? 'auto' : 'manual';
    }

    /** Workers to run right now. */
    public static function desired(): int
    {
        return self::manual() ?? self::auto();
    }

    /**
     * True while the scheduler itself runs, the only time the worker events are needed.
     * (schedule:finish is on the list because background events call it when they end.)
     */
    public static function scheduling(): bool
    {
        return in_array($_SERVER['argv'][1] ?? '', ['schedule:run', 'schedule:work', 'schedule:finish', 'schedule:list', 'schedule:test'], true);
    }

    /**
     * One background worker per slot, every minute. Each lives 60 seconds and the next minute's starts
     * right as it ends, so there is no gap. There is deliberately no overlap lock: the database queue
     * hands every job to a single worker, and the lock (released by schedule:finish after each worker)
     * proved unreliable, leaving most slots without a worker.
     */
    public static function register(Schedule $schedule): void
    {
        try {
            $count = self::desired();
        } catch (Throwable) {
            // Database not reachable (yet): still keep the queue moving.
            $count = self::auto();
        }

        foreach (range(1, $count) as $i) {
            $schedule->command("queue:work --queue=emails,default --sleep=2 --max-time=60 --tries=4 --name=mailroute-{$i}")
                ->everyMinute()
                ->runInBackground();
        }
    }

    private static function detect(): int
    {
        $counts = array_filter([self::osCores(), ...(PHP_OS_FAMILY === 'Linux' ? self::linuxLimits() : [])]);

        return $counts === [] ? 1 : max(1, min($counts));
    }

    private static function osCores(): int
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return (int) getenv('NUMBER_OF_PROCESSORS');
        }

        if (PHP_OS_FAMILY === 'Linux') {
            $info = @file_get_contents('/proc/cpuinfo');
            if ($info !== false && ($n = preg_match_all('/^processor\s*:/m', $info)) > 0) {
                return $n;
            }
        }

        return (int) self::run(PHP_OS_FAMILY === 'Darwin' ? 'sysctl -n hw.ncpu' : 'nproc');
    }

    /**
     * Limits that are lower than the visible cores (containers, cgroups, cpusets).
     *
     * @return list<int>
     */
    private static function linuxLimits(): array
    {
        $limits = [];

        $v2 = @file_get_contents('/sys/fs/cgroup/cpu.max');
        if (is_string($v2) && ($n = self::parseCpuMax($v2)) !== null) {
            $limits[] = $n;
        }

        $quota = @file_get_contents('/sys/fs/cgroup/cpu/cpu.cfs_quota_us');
        $period = @file_get_contents('/sys/fs/cgroup/cpu/cpu.cfs_period_us');
        if (is_string($quota) && is_string($period) && ($n = self::parseCpuMax(trim($quota).' '.trim($period))) !== null) {
            $limits[] = $n;
        }

        foreach (['/sys/fs/cgroup/cpuset.cpus.effective', '/sys/fs/cgroup/cpuset/cpuset.cpus'] as $file) {
            $set = @file_get_contents($file);
            if (is_string($set) && ($n = self::countCpuList($set)) > 0) {
                $limits[] = $n;
            }
        }

        return $limits;
    }

    /** "max 100000" (no limit) or "200000 100000" (quota period) as whole cores; null when there is no limit. */
    public static function parseCpuMax(string $value): ?int
    {
        $parts = preg_split('/\s+/', trim($value));
        if (count($parts) < 2 || ! is_numeric($parts[0]) || ! is_numeric($parts[1]) || (float) $parts[0] <= 0 || (float) $parts[1] <= 0) {
            return null;
        }

        return max(1, (int) ceil((float) $parts[0] / (float) $parts[1]));
    }

    /** Number of CPUs in a list like "0-3,8,10-11". */
    public static function countCpuList(string $list): int
    {
        $total = 0;
        foreach (explode(',', trim($list)) as $range) {
            $range = trim($range);
            if (preg_match('/^(\d+)-(\d+)$/', $range, $m) && (int) $m[2] >= (int) $m[1]) {
                $total += (int) $m[2] - (int) $m[1] + 1;
            } elseif (ctype_digit($range)) {
                $total++;
            }
        }

        return $total;
    }

    private static function run(string $command): string
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (! function_exists('shell_exec') || in_array('shell_exec', $disabled, true)) {
            return '';
        }

        return trim((string) @shell_exec($command.' 2>/dev/null'));
    }
}
