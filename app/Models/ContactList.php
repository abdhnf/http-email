<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ContactList extends Model
{
    protected $fillable = ['name', 'description'];

    protected static function booted(): void
    {
        // Without its list a broadcast goes to every contact, so a draft for this list must not survive it.
        static::deleting(fn (ContactList $list) => Broadcast::where('contact_list_id', $list->id)
            ->where('status', 'draft')
            ->update(['status' => 'canceled', 'finished_at' => now()]));
    }

    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'contact_list_contact')->withPivot('added_at');
    }
}
