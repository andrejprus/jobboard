<?php

namespace App\Models\Messaging;

use Database\Factories\Messaging\MessageAttachmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageAttachment extends Model
{
    /** @use HasFactory<MessageAttachmentFactory> */
    use HasFactory;

    protected $fillable = ['name', 'mime', 'size_bytes', 'position', 'storage_path'];

    protected $hidden = ['storage_path'];

    public function supportsInlinePreview(): bool
    {
        return in_array($this->mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
