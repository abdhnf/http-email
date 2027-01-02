<?php

namespace App\Livewire\Concerns;

use App\Models\Mailbox;
use App\Models\MemberNotice;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Who may open a mailbox, for the dashboard and the Mini App. Needs the permission manage_mailboxes, not membership. */
trait GrantsAccess
{
    public const ACCESS = ['none' => 'No access', 'read' => 'Read only', 'reply' => 'Read and reply'];

    /** Access per user id, a key of ACCESS. @var array<int, string> */
    public array $access = [];

    private function readAccess(Mailbox $mailbox): void
    {
        $this->access = $mailbox->members->mapWithKeys(fn (User $u) => [$u->id => $u->pivot->can_reply ? 'reply' : 'read'])->all();
    }

    /** @return array<string, list<mixed>> */
    private function accessRules(): array
    {
        return ['access.*' => [Rule::in(array_keys(self::ACCESS))]];
    }

    private function saveAccess(Mailbox $mailbox): void
    {
        $members = collect($this->access)->filter(fn ($level) => $level !== 'none');
        $known = User::whereIn('id', $members->keys())->pluck('id');

        // Together, so that nobody gets access without the other members being told.
        DB::transaction(function () use ($mailbox, $members, $known) {
            Mailbox::whereKey($mailbox->id)->lockForUpdate()->first();
            $before = $mailbox->members()->pluck('users.id')->all();
            $changes = $mailbox->members()->sync($members->only($known)->map(fn ($level) => ['can_reply' => $level === 'reply'])->all());
            MemberNotice::membersChanged($mailbox, $before, $changes['attached'], $changes['detached'], auth()->user());
        });
    }

    /** @return Collection<int, User> */
    private function people(): Collection
    {
        return User::with('role')->where('is_active', true)->orderBy('name')->get();
    }
}
