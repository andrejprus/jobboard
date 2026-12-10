<?php

namespace App\Models\ContentManagement;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $message
 * @property Carbon|null $created_at
 * @property CarbonImmutable|null $resolved_at
 */
final class ContactMessage extends Model
{
    protected $fillable = ['name', 'email', 'message'];

    protected function casts(): array
    {
        return [
            'name' => 'encrypted',
            'email' => 'encrypted',
            'message' => 'encrypted',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
