<?php

namespace App\Livewire;

use App\Inbound\InboxStats;
use App\Inbound\ReplyStats;
use App\Inbound\WorkerStatus;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Counts only: whoever manages mailboxes is not necessarily allowed to read them. */
#[Title('Inbox health')]
class InboxHealth extends Component
{
    #[Url(except: 7)]
    public int $range = 7;

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('manage_mailboxes');
    }

    public function render(WorkerStatus $worker)
    {
        if (! array_key_exists($this->range, Overview::RANGES)) {
            $this->range = 7;
        }
        $stats = new InboxStats($this->range);
        $replies = new ReplyStats($stats->since);

        return view('livewire.inbox-health', [
            'ranges' => Overview::RANGES,
            'worker' => $worker->state(),
            'lastSeen' => $worker->lastSeen(),
            'report' => $worker->report(),
            'summary' => $stats->summary(),
            'volume' => $stats->volume(),
            'unread' => InboxStats::unread(),
            'stuck' => InboxStats::stuck(),
            'storage' => InboxStats::storageBytes(),
            'firstReply' => $replies->firstReply(),
            'waiting' => $replies->waiting(),
            'mailboxes' => $stats->mailboxes(),
        ]);
    }
}
