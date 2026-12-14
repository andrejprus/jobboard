<?php

namespace App\Models\TalentPools;

use App\Models\Applications\Application;
use App\Models\Media\Concerns\HasRecruitmentDocuments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RecruitmentTalentEntry extends Model
{
    use HasRecruitmentDocuments;

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<RecruitmentTalentList, $this> */
    public function talentList(): BelongsTo
    {
        return $this->belongsTo(RecruitmentTalentList::class, 'list_id');
    }

    protected function casts(): array
    {
        return ['tags' => 'array', 'note_document' => 'array', 'retain_until' => 'immutable_datetime', 'remind_at' => 'immutable_datetime'];
    }
}
