<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CandidatePrivacyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'profile_visibility' => $this->resource['profile_visibility'],
            'show_contact_to_employers' => $this->resource['show_contact_to_employers'],
            'profile_audience' => $this->resource['profile_audience'],
            'hidden_company_ids' => $this->resource['hidden_company_ids'],
            'visible_contacts' => $this->resource['visible_contacts'],
            'show_work_history' => $this->resource['show_work_history'],
            'recommendations_enabled' => $this->resource['recommendations_enabled'],
            'field_visibility' => $this->resource['field_visibility'],
            'marketing_opt_in' => $this->resource['marketing_opt_in'],
            'marketing_consent_changed_at' => $this->resource['marketing_consent_changed_at'],
            'terms_accepted_at' => $this->resource['terms_accepted_at'],
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'private, no-store');
    }
}
