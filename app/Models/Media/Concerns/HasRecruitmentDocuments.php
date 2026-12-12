<?php

namespace App\Models\Media\Concerns;

use App\Models\Media\RecruitmentDocument;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasRecruitmentDocuments
{
    /** @return MorphMany<RecruitmentDocument, $this> */
    public function recruitmentDocuments(): MorphMany
    {
        return $this->morphMany(RecruitmentDocument::class, 'subject');
    }
}
