<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InboundAttachment extends Model
{
    protected $fillable = ['inbound_email_id', 'filename', 'content_type', 'content_id', 'path', 'size'];

    public function email(): BelongsTo
    {
        return $this->belongsTo(InboundEmail::class, 'inbound_email_id');
    }
}
