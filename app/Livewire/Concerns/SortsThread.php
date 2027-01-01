<?php

namespace App\Livewire\Concerns;

/** Star, archive, trash and unread, for the dashboard and the Mini App. Needs ReadsThread. */
trait SortsThread
{
    /** Back to the list, which shows this message. */
    abstract private function leave(string $message);

    public function toggleStar(string $id): void
    {
        $email = $this->thread()->inboundEmails()->findOrFail($id);
        $email->update(['is_starred' => ! $email->is_starred]);
    }

    public function markUnread()
    {
        $this->thread()->inboundEmails()->latest('received_at')->first()?->update(['is_read' => false]);

        return $this->leave('Marked as unread');
    }

    public function archive()
    {
        $this->thread()->inboundEmails()->update(['archived_at' => now()]);

        return $this->leave('Conversation archived');
    }

    public function trash()
    {
        $this->thread()->inboundEmails()->update(['trashed_at' => now()]);

        return $this->leave('Moved to trash');
    }

    /** From the archive or the trash back to the inbox. */
    public function restore(): void
    {
        $this->thread()->inboundEmails()->update(['archived_at' => null, 'trashed_at' => null]);
        $this->dispatch('toast', message: 'Moved to the inbox');
    }
}
