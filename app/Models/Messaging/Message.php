<?php

namespace App\Models\Messaging;

use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $read_at
 */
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

    /** @return HasMany<MessageAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(MessageAttachment::class)->orderBy('position');
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
