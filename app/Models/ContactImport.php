<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactImport extends Model
{
    public const STATUSES = ['pending', 'running', 'completed', 'failed'];

    protected $fillable = [
        'filename', 'original_filename', 'format', 'sheet', 'contact_list_id', 'mapping', 'update_existing',
        'status', 'total_rows', 'created', 'updated', 'skipped', 'failed_rows', 'errors', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'mapping' => 'array',
            'update_existing' => 'boolean',
            'errors' => 'array',
        ];
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(ContactList::class, 'contact_list_id');
    }

    public function isRunning(): bool
    {
        return in_array($this->status, ['pending', 'running'], true);
    }

    public function processed(): int
    {
        return $this->created + $this->updated + $this->skipped + $this->failed_rows;
    }

    /** 0-100 for the progress bar; a file with no rows counts as done. */
    public function progressPercent(): int
    {
        if ($this->status === 'completed') {
            return 100;
        }

        return $this->total_rows > 0 ? min(100, (int) round($this->processed() / $this->total_rows * 100)) : 0;
    }
}
