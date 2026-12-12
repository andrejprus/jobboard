<?php

namespace App\Models\AtsPipeline;

use App\Models\Applications\Application;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string,mixed>|null $body_document
 */
final class RecruitmentNote extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['author_id', 'body', 'body_document'];

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['body_document' => 'array'];
    }
}
