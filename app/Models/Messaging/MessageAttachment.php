<?php

namespace App\Models\Messaging;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageAttachment extends Model
{
    protected $fillable = ['name', 'mime', 'size_bytes', 'position', 'storage_path'];

    protected $hidden = ['storage_path'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
