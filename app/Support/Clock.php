<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * The time people see. Everything is stored and calculated in UTC; only what is shown, and what somebody
 * types into a form, is in mailroute.display_timezone. Never give a local() time to a query: the database
 * layer drops the offset, so convert it with ->utc() first.
 */
final class Clock
{
    public const FORMAT = 'j M Y, H:i';

    public static function zone(): string
    {
        return (new DateTimeZone((string) config('mailroute.display_timezone')))->getName();
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone());
    }

    /** @return ($at is null ? null : CarbonImmutable) */
    public static function local(?DateTimeInterface $at): ?CarbonImmutable
    {
        return $at ? CarbonImmutable::instance($at)->setTimezone(self::zone()) : null;
    }

    /** "2 Jan 2027, 10:05 WIB" */
    public static function show(DateTimeInterface $at, string $format = self::FORMAT): string
    {
        return self::local($at)->format($format.' T');
    }

    /** "2 Jan 2027, 10:05 +0700", for readers elsewhere, who may not know the abbreviation. */
    public static function withOffset(DateTimeInterface $at): string
    {
        return self::local($at)->format(self::FORMAT.' O');
    }

    /** "WIB", or an offset for a zone without an abbreviation. */
    public static function label(): string
    {
        return self::now()->format('T');
    }

    /** What somebody typed into a form, as UTC. Throws when it is not a date. */
    public static function read(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, self::zone())->utc();
    }

    /** SQL for a UTC timestamp column on the clock people see, to group by their hours and days. */
    public static function sql(string $column): string
    {
        return "({$column} at time zone 'UTC' at time zone '".self::zone()."')";
    }
}
