<?php

namespace App\Auth;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Slows down guessing: after a few free tries, every try starts a pause that doubles up to a maximum.
 * A pause instead of a lock, so failing on purpose does not shut somebody else out for long.
 */
final readonly class Backoff
{
    /** Tries are forgotten a day after the first one. */
    private const MEMORY = 86400;

    public function __construct(private string $key, private int $free, private int $firstPause, private int $maxPause) {}

    /**
     * Take a try before checking the password or code, so that requests sent at the same moment count too.
     *
     * @return int 0 when the try is allowed, otherwise the seconds to wait
     */
    public function attempt(): int
    {
        if (($left = $this->secondsLeft()) > 0) {
            return $left;
        }

        $extra = RateLimiter::hit($this->key, self::MEMORY) - $this->free;
        if ($extra <= 0) {
            return 0;
        }

        $pause = min($this->maxPause, $this->firstPause * 2 ** min($extra - 1, 20));

        return Cache::add("{$this->key}:pause", now()->timestamp + $pause, $pause) ? 0 : max(1, $this->secondsLeft());
    }

    public function clear(): void
    {
        RateLimiter::clear($this->key);
        Cache::forget("{$this->key}:pause");
    }

    /** "20 seconds" or "3 minutes", for a message to the user. */
    public static function describe(int $seconds): string
    {
        [$count, $unit] = $seconds < 60 ? [$seconds, 'second'] : [(int) ceil($seconds / 60), 'minute'];

        return $count.' '.str($unit)->plural($count);
    }

    private function secondsLeft(): int
    {
        return max(0, (int) Cache::get("{$this->key}:pause") - Carbon::now()->timestamp);
    }
}
