<?php

namespace App\Models\Notifications;

use App\Models\Jobs\JobListing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property-read string|null $message_document */
final class CabinetNotification extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** @return BelongsTo<JobListing, $this> */
    public function relatedJob(): BelongsTo
    {
        $job = $this->belongsTo(JobListing::class, 'related_id');
        $job->publiclyVisible();

        return $job;
    }
}
