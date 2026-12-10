<?php

namespace App\Data\CompanyTeams;

use Illuminate\Support\Arr;

final readonly class TeamMemberData
{
    /**
     * @param  array{position?: ?string, department_id?: ?int, permissions?: list<string>, active?: bool}  $attributes
     * @param  list<int>|null  $jobIds
     */
    public function __construct(public array $attributes, public ?array $jobIds) {}

    public static function fromValidated(array $data): self
    {
        return new self(
            attributes: Arr::only($data, ['position', 'department_id', 'permissions', 'active']),
            jobIds: isset($data['job_ids']) ? array_values(array_map(intval(...), $data['job_ids'])) : null,
        );
    }
}
