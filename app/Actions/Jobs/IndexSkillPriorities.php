<?php

namespace App\Actions\Jobs;

use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobSkill;

final class IndexSkillPriorities
{
    public function execute(JobFormDetails $form, bool $force = false): void
    {
        $required = array_map('intval', $form->data['required_skill_ids'] ?? []);
        if (! $force && $required === array_map('intval', $form->getOriginal('data')['required_skill_ids'] ?? [])) {
            return;
        }

        $links = JobSkill::query()->where('job_listing_id', $form->getKey());
        (clone $links)->where('required', true)->whereNotIn('skill_id', $required)->update(['required' => false]);
        if ($required !== []) {
            $links->where('required', false)->whereIn('skill_id', $required)->update(['required' => true]);
        }
    }
}
