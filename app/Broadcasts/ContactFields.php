<?php

namespace App\Broadcasts;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The custom field names that actually exist on contacts, used to offer
 * variables in the template editor and the broadcast wizard.
 *
 * Cached because the editor re-renders on every debounce while typing; the
 * contact model and the importer drop the cache so a new column shows up
 * immediately instead of after the TTL.
 */
final class ContactFields
{
    public const CACHE_KEY = 'contacts.custom.keys';

    public const LIMIT = 40;

    /** @return list<string> */
    public static function customKeys(): array
    {
        return Cache::remember(self::CACHE_KEY, 60, function (): array {
            try {
                $rows = DB::select(
                    "select distinct k from contacts, lateral jsonb_object_keys(coalesce(custom, '{}'::jsonb)) as k order by k limit ".self::LIMIT
                );
            } catch (Throwable) {
                return [];
            }

            return array_map(fn ($row) => (string) $row->k, $rows);
        });
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
