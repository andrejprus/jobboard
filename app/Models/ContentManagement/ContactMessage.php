<?php

namespace App\Models\ContentManagement;

use App\Enums\ContentManagement\ContactMessageCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $message
 * @property ContactMessageCategory|null $category
 * @property string|null $subject
 * @property Carbon|null $created_at
 * @property CarbonImmutable|null $resolved_at
 */
final class ContactMessage extends Model
{
    protected $fillable = ['name', 'email', 'message', 'subject', 'category', 'privacy_accepted_at'];

    protected function casts(): array
    {
        return [
            'name' => 'encrypted',
            'email' => 'encrypted',
            'message' => 'encrypted',
            'subject' => 'encrypted',
            'category' => ContactMessageCategory::class,
            'privacy_accepted_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
