<?php

namespace App\Livewire\Concerns;

use App\Models\Mailbox;
use App\Models\MailThread;
use App\Models\MemberNotice;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** The list of conversations, for the dashboard and the Mini App. Only mail of the user's own mailboxes. */
trait ListsThreads
{
    use WithPagination;

    #[Url(except: 'inbox')]
    public string $folder = 'inbox';

    #[Url(except: '')]
    public string $mailbox = '';

    #[Url(except: '')]
    public string $search = '';

    public function updating(string $name): void
    {
        if (in_array($name, ['folder', 'mailbox', 'search'], true)) {
            $this->resetPage();
        }
    }

    #[On('inbox-mail')]
    public function mailArrived(): void
    {
        // Rendering again is all it takes.
    }

    /** Up to and including this one. */
    public function dismissNotices(int $last): void
    {
        MemberNotice::where('user_id', auth()->id())->where('id', '<=', $last)->delete();
    }

    private function threads(string $folder): Builder
    {
        return MailThread::accessibleBy(auth()->user())
            ->when(ctype_digit($this->mailbox), fn ($q) => $q->where('mailbox_id', (int) $this->mailbox))
            ->inFolder($folder);
    }

    /** @return array<string, mixed> for the view */
    private function threadList(): array
    {
        $folder = array_key_exists($this->folder, MailThread::FOLDERS) ? $this->folder : 'inbox';
        $mailboxes = Mailbox::accessibleBy(auth()->user())->orderBy('address')->get();
        $term = trim($this->search);

        $threads = $this->threads($folder)
            ->when($term !== '', function ($q) use ($term, $folder) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';
                if ($folder === 'sent') {
                    $q->whereHas('sentEmails', fn ($q) => $q->where(fn ($q) => $q
                        ->where('subject', 'ilike', $like)
                        ->orWhereRaw('emails."to"::text ilike ?', [$like])
                        ->orWhereRaw('emails.cc::text ilike ?', [$like])
                        ->orWhere('text', 'ilike', $like)));

                    return;
                }
                $q->whereHas('inboundEmails', fn ($q) => $q->where(fn ($q) => $q
                    ->where('subject', 'ilike', $like)
                    ->orWhere('from_name', 'ilike', $like)
                    ->orWhere('from_email', 'ilike', $like)
                    ->orWhere('text', 'ilike', $like)
                    ->orWhere('snippet', 'ilike', $like)));
            })
            ->with(['mailbox', 'inboundEmails' => fn ($q) => $q
                // Without the bodies: a page of long emails would be megabytes.
                ->select(['id', 'thread_id', 'mailbox_id', 'envelope_from', 'from_name', 'from_email', 'subject', 'snippet', 'status', 'is_read', 'is_starred', 'received_at'])
                ->withCount('attachments')
                ->orderBy('received_at')])
            ->withCount('sentEmails')
            // Sent shows what we wrote, the other folders what we received.
            ->when($folder === 'sent', fn ($q) => $q
                ->with(['sentEmails' => fn ($q) => $q
                    ->select(['id', 'thread_id', 'to', 'cc', 'status', 'created_at'])->selectRaw('left("text", 200) as "text"')
                    ->withCount('attachments')
                    ->orderBy('created_at')])
                ->withMax('sentEmails', 'created_at')->orderByDesc('sent_emails_max_created_at'))
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->paginate(25);

        return [
            'threads' => $threads,
            'mailboxes' => $mailboxes,
            'unread' => $this->threads('inbox')->unread()->count(),
            'current' => $folder,
            // Oldest first and a few at a time: dismissing them brings up the next.
            'notices' => MemberNotice::where('user_id', auth()->id())->orderBy('id')->limit(5)->get(),
            'canCompose' => auth()->user()->can('send_emails') && Mailbox::writableBy(auth()->user())->exists(),
        ];
    }
}
