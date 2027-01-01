<?php

namespace App\Inbound;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How fast received mail is answered, per mailbox and never per person.
 *
 * - An answer is a reply from the inbox that did not fail and was not canceled. A forward is not an answer.
 * - Bounces and automated mail never wait for an answer, and a conversation that starts with automated mail
 *   is left out completely, also when somebody replied to it.
 * - Conversations we started have no first reply of ours to measure. Their answers can still wait for us.
 */
class ReplyStats
{
    /** Somebody has waited too long after this. */
    public const OVERDUE_HOURS = 24;

    /** Mail from a person: not a bounce (those have no envelope sender) and not automated. */
    private const FROM_A_PERSON = "i.envelope_from <> '' and i.is_automated is not true";

    /** The first real message of each conversation decides whether it counts. */
    private const CONVERSATIONS = <<<'SQL'
        firsts as (
            select distinct on (thread_id) thread_id, mailbox_id, received_at, is_automated
            from inbound_emails
            where thread_id is not null and envelope_from <> ''
            order by thread_id, received_at, id
        ),
        answers as (
            select thread_id, created_at
            from emails
            where thread_id is not null and inbox_mode in ('reply', 'reply_all') and status not in ('failed', 'canceled')
        )
        SQL;

    public function __construct(private readonly CarbonImmutable $since) {}

    /**
     * Conversations that started in the period.
     *
     * @return array<int, array{median: ?float, answered: int, unanswered: int}> by mailbox id; 0 is all together
     */
    public function firstReply(): array
    {
        $rows = DB::select('with '.self::CONVERSATIONS.<<<'SQL'
            , timed as (
                select f.mailbox_id, (
                    select extract(epoch from min(a.created_at) - f.received_at)
                    from answers a where a.thread_id = f.thread_id and a.created_at >= f.received_at
                ) as seconds
                from firsts f
                where f.received_at >= ? and f.is_automated is not true
                    and not exists (select 1 from emails e where e.thread_id = f.thread_id and e.inbox_mode = 'new')
            )
            select coalesce(mailbox_id, 0) as mailbox_id,
                percentile_cont(0.5) within group (order by seconds) as median,
                count(seconds) as answered,
                count(*) - count(seconds) as unanswered
            from timed
            group by grouping sets ((mailbox_id), ())
            SQL, [$this->since]);

        return array_column(array_map(fn ($r) => [
            'id' => (int) $r->mailbox_id,
            'value' => ['median' => $r->median === null ? null : (float) $r->median, 'answered' => (int) $r->answered, 'unanswered' => (int) $r->unanswered],
        ], $rows), 'value', 'id');
    }

    /**
     * Conversations in the inbox with somebody waiting for more than 24 hours. The clock starts at the oldest
     * message since our last answer, so a reminder from the sender does not reset it. "overdue" went past the
     * 24 hours in the period, "earlier" before it and is still waiting.
     *
     * @return array<int, array{overdue: int, earlier: int}> by mailbox id; 0 is all together
     */
    public function waiting(): array
    {
        $limit = CarbonImmutable::now()->subHours(self::OVERDUE_HOURS);
        $rows = DB::select('with '.self::CONVERSATIONS.', waiting as (
                select i.mailbox_id, min(i.received_at) as waiting_since
                from inbound_emails i
                join firsts f on f.thread_id = i.thread_id and f.is_automated is not true
                where '.self::FROM_A_PERSON.' and i.archived_at is null and i.trashed_at is null
                    and not exists (select 1 from answers a where a.thread_id = i.thread_id and a.created_at >= i.created_at)
                group by i.thread_id, i.mailbox_id
            )
            select coalesce(mailbox_id, 0) as mailbox_id,
                count(*) filter (where waiting_since >= ?) as overdue,
                count(*) filter (where waiting_since < ?) as earlier
            from waiting
            where waiting_since < ?
            group by grouping sets ((mailbox_id), ())', [
            $this->since->subHours(self::OVERDUE_HOURS), $this->since->subHours(self::OVERDUE_HOURS), $limit,
        ]);

        return array_column(array_map(fn ($r) => [
            'id' => (int) $r->mailbox_id,
            'value' => ['overdue' => (int) $r->overdue, 'earlier' => (int) $r->earlier],
        ], $rows), 'value', 'id');
    }
}
