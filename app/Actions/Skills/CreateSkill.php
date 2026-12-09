<?php

namespace App\Actions\Skills;

use App\Models\Skills\Skill;
use App\Services\Audit\AuditLogger;

final readonly class CreateSkill
{
    public function __construct(private AuditLogger $audit) {}

    public function run(string $name): Skill
    {
        $skill = Skill::create(['name' => trim($name)]);
        $this->audit->record('references.created', $skill, ['kind' => 'skills']);

        return $skill;
    }
}
