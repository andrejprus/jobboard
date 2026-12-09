<?php

namespace App\Models\Messaging;

use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Message extends Model
{
    use HasFactory;

    public const DELIVERY_RELATIONS = ['sender:id,name', 'attachments'];

    protected $guarded = ['id'];

    /**
     * A new message bumps its conversation to the top of the list.
     *
     * @var list<string>
     */
    protected $touches = ['conversation'];

    protected $hidden = ['client_nonce', 'client_digest'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MessageAttachment::class)->orderBy('position');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
