<?php

namespace App\Http\Resources\Identity;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class OnboardingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'company_id' => $this->resource['company_id'],
            'version' => $this->resource['version'],
            'current_step' => $this->resource['current_step']?->value,
            'finished_at' => $this->resource['finished_at'],
            'can_finish' => $this->resource['can_finish'],
            'steps' => array_map(static fn (array $step): array => [
                'id' => $step['step']->value,
                'status' => $step['state']->value,
                'required' => $step['step']->required(),
            ], $this->resource['steps']),
        ];
    }
}
