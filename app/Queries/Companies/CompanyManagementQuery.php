<?php

namespace App\Queries\Companies;

use App\Models\AtsPipeline\RecruitmentStageDefinition;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;

final class CompanyManagementQuery
{
    /** Load editable relationships and return the company's scoped selection options. */
    public function forEditor(Company $company, ?User $actor): array
    {
        $company->load([
            'offices' => fn ($relation) => $relation->with('country:id,code')->orderByDesc('is_headquarters')->orderBy('id'),
            'contacts' => fn ($relation) => $relation->orderBy('id'),
            'socialLinks' => fn ($relation) => $relation->orderBy('sort_order')->orderBy('id'),
            'departments' => fn ($relation) => $relation->orderBy('sort_order')->orderBy('id'),
            'catalogSelections' => fn ($relation) => $relation->orderBy('kind')->orderBy('id'),
            'hiringStages' => fn ($relation) => $relation->orderBy('sort_order')->orderBy('id'),
            'certifications' => fn ($relation) => $relation->orderBy('id'),
            'profileActivity' => fn ($relation) => $relation->limit(12),
        ]);

        if ($actor === null) {
            return [];
        }

        return [
            'parent_company_options' => CompanyAccess::companies($actor)->whereKeyNot($company->id)->orderBy('name')
                ->get(['id', 'name'])->map(fn ($row) => ['value' => $row->id, 'label' => $row->name]),
            'member_options' => $company->members()->where('active', true)->with('user:id,name')->orderBy('id')
                ->get(['id', 'user_id'])->filter(fn ($row) => $row->user !== null)
                ->map(fn ($row) => ['value' => $row->id, 'label' => (string) $row->user?->getAttribute('name')])->values(),
            'pipeline_options' => RecruitmentStageDefinition::query()->whereBelongsTo($company)->orderBy('position')
                ->get(['id', 'name'])->map(fn ($row) => ['value' => $row->id, 'label' => $row->name]),
            'document_options' => $company->documents()->whereIn('type', ['certificate', 'verification_document'])->orderBy('title')
                ->get(['id', 'title'])->map(fn ($row) => ['value' => $row->id, 'label' => $row->title]),
        ];
    }
}
