<?php

namespace App\Livewire\Concerns;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Number;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Files picked in <x-ui.attachments>, kept as temporary uploads until the email is sent. */
trait WithAttachments
{
    use WithFileUploads;

    /** @var array<int, TemporaryUploadedFile> */
    public array $files = [];

    /** Together. Gmail, Outlook and most other servers refuse larger mail. */
    public static function maxAttachmentBytes(): int
    {
        return 25 * 1024 * 1024;
    }

    public static function maxAttachments(): int
    {
        return 20;
    }

    /** One file: the limits of PHP on this server can be lower than ours. */
    public static function maxAttachmentFileBytes(): int
    {
        return (int) min(self::maxAttachmentBytes(), UploadedFile::getMaxFilesize());
    }

    /** Checked after every upload, so a file that does not fit is reported while the user still has the picker in mind. */
    public function updatedFiles(): void
    {
        $this->resetErrorBag('files');
        $total = 0;
        $kept = [];
        $refused = [];

        foreach ($this->attachments() as $file) {
            $size = (int) $file->getSize();
            if ($size === 0 || $total + $size > self::maxAttachmentBytes() || count($kept) >= self::maxAttachments()) {
                $refused[] = $size === 0 ? "{$file->getClientOriginalName()} is empty." : "{$file->getClientOriginalName()} was not added. The limit is ".self::maxAttachments().' files and '.Number::fileSize(self::maxAttachmentBytes()).' together.';
                $file->delete();

                continue;
            }
            $total += $size;
            $kept[] = $file;
        }

        $this->files = $kept;
        if ($refused !== []) {
            $this->addError('files', implode(' ', $refused));
        }
    }

    /** @return list<TemporaryUploadedFile> */
    protected function attachments(): array
    {
        return array_values(array_filter($this->files, fn ($f) => $f instanceof TemporaryUploadedFile && $f->exists()));
    }

    protected function forgetAttachments(): void
    {
        foreach ($this->attachments() as $file) {
            $file->delete();
        }
        $this->files = [];
        $this->resetErrorBag('files');
    }
}
