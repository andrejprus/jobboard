<?php

namespace App\Models\Moderation;

use App\Enums\Moderation\ReportReason;
use App\Enums\Moderation\ReportStatus;
use App\Models\Users\User;
use Database\Factories\Moderation\ReportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * A complaint about a job, a company or a user (see App\Enums\Moderation\ReportTarget), filed by an account and
 * resolved or dismissed by an administrator with `admin.moderation`.
 *
 * @property ReportReason $reason
 * @property ReportStatus $status
 * @property Carbon|null $resolved_at
 */
class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use HasFactory;

    protected $guarded = ['id', 'status', 'resolved_by', 'resolved_at', 'resolution_note'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'reason' => ReportReason::class,
            'status' => ReportStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasOne<ReportAssignment, $this> */
    public function assignment(): HasOne
    {
        return $this->hasOne(ReportAssignment::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->where('status', ReportStatus::Open->value);
    }
}
