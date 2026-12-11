<?php

namespace App\Models\Tasks;

use App\Enums\Tasks\TaskStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RecruitmentTask extends Model
{
    protected $guarded = ['id'];

    /** @param Builder<self> $tasks */
    public function scopeDue(Builder $tasks): void
    {
        $tasks->where('due_at', '<=', now())->where('status', '!=', TaskStatus::Done);
    }

    /** @return BelongsTo<self, $this> */
    public function ownTask(): BelongsTo
    {
        return $this->belongsTo(self::class, $this->getKeyName());
    }
}
