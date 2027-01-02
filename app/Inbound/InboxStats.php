<?php

namespace App\Inbound;

use App\Models\InboundEmail;
use App\Models\Mailbox;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers about received mail, over all mailboxes. Shown to people who may not read the mail itself, so
 * nothing in here may return a subject, a sender or content.
 */
class InboxStats
{
    /** From the Worker to the database, for 95 of 100 emails. Slower than this is worth a warning. */
    public const SLOW_SECONDS = 120;

    /** Midnight on the clock people see, in UTC for the queries. */
    public readonly CarbonImmutable $since;

    /** @param  int  $days  1 is today, counted per hour */
    public function __construct(private readonly int $days)
    {
        $this->since = Clock::now()->startOfDay()->subDays($days - 1)->utc();
    }

    public function received(): int
    {
        return InboundEmail::where('received_at', '>=', $this->since)->count();
    }

    /** Right now, whatever the period. */
    public static function unread(): int
    {
        return InboundEmail::where('is_read', false)->whereNull('archived_at')->whereNull('trashed_at')->count();
    }

    /** Right now, whatever the period. */
    public static function stuck(): int
    {
        return InboundEmail::stuck()->count();
    }

    /** Right now: the .eml files plus the attachments taken out of them. */
    public static function storageBytes(): int
    {
        return (int) InboundEmail::sum('raw_size') + (int) DB::table('inbound_attachments')->sum('size');
    }

    /** @return list<array{label: string, month: string, date: string, n: int}> one per hour or day, empty ones too */
    public function volume(): array
    {
        $hourly = $this->days === 1;
        $counts = InboundEmail::where('received_at', '>=', $this->since)
            ->selectRaw('to_char('.Clock::sql('received_at').", '".($hourly ? 'YYYY-MM-DD HH24' : 'YYYY-MM-DD')."') as bucket, count(*) as n")
            ->groupBy('bucket')
            ->pluck('n', 'bucket');

        $start = Clock::local($this->since);

        return array_map(function (int $i) use ($hourly, $counts, $start) {
            $at = $hourly ? $start->addHours($i) : $start->addDays($i);

            return [
                'label' => $at->format($hourly ? 'H' : ($this->days > 7 ? 'j' : 'D')),
                'month' => ! $hourly && $this->days > 7 && ($i === 0 || $at->day === 1) ? $at->format('M') : '',
                'date' => $at->format($hourly ? 'D, j M · H:00' : 'D, j M'),
                'n' => (int) ($counts[$at->format($hourly ? 'Y-m-d H' : 'Y-m-d')] ?? 0),
            ];
        }, range(0, ($hourly ? 24 : $this->days) - 1));
    }

    /** @return array{received: int, attachments: ?float, size: ?int, median: ?float, p95: ?float, failed: int, dmarc: int} */
    public function summary(): array
    {
        $seconds = 'greatest(0, extract(epoch from (created_at - received_at)))';
        $row = InboundEmail::where('received_at', '>=', $this->since)
            ->selectRaw('count(*) as n')
            ->selectRaw('count(*) filter (where exists (select 1 from inbound_attachments a where a.inbound_email_id = inbound_emails.id)) as with_attachments')
            ->selectRaw('avg(raw_size) as size')
            ->selectRaw("percentile_cont(0.5) within group (order by {$seconds}) as median")
            ->selectRaw("percentile_cont(0.95) within group (order by {$seconds}) as p95")
            ->selectRaw("count(*) filter (where status = 'failed') as failed")
            ->selectRaw('count(*) filter (where auth_results ~* ?) as dmarc', [InboundEmail::DMARC_FAILED_SQL])
            ->toBase()->first();
        $n = (int) $row->n;

        return [
            'received' => $n,
            'attachments' => $n > 0 ? $row->with_attachments / $n * 100 : null,
            'size' => $n > 0 ? (int) round((float) $row->size) : null,
            'median' => $n > 0 ? (float) $row->median : null,
            'p95' => $n > 0 ? (float) $row->p95 : null,
            'failed' => (int) $row->failed,
            'dmarc' => (int) $row->dmarc,
        ];
    }

    /** Every mailbox, the busiest first. */
    public function mailboxes(): Collection
    {
        return Mailbox::query()
            ->select(['id', 'address', 'is_active'])
            ->withCount([
                'inboundEmails as received' => fn ($q) => $q->where('received_at', '>=', $this->since),
                'inboundEmails as unread' => fn ($q) => $q->where('is_read', false)->whereNull('archived_at')->whereNull('trashed_at'),
                'inboundEmails as unreadable' => fn ($q) => $q->where('received_at', '>=', $this->since)->where('status', 'failed'),
                'inboundEmails as dmarc' => fn ($q) => $q->where('received_at', '>=', $this->since)->failedDmarc(),
            ])
            ->orderByDesc('received')
            ->orderBy('address')
            ->get();
    }
}
