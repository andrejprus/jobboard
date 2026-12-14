<?php

namespace App\Models\Recruitment;

use App\Models\Applications\Application;
use App\Models\Media\Concerns\HasRecruitmentDocuments;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RecruitmentScorecard extends Model
{
    use HasRecruitmentDocuments;

    /** @return BelongsTo<RecruitmentScorecardTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(RecruitmentScorecardTemplate::class);
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
