<?php

namespace App\Queries\JobOffers;

use App\Enums\Applications\ApplicationStatus;
use App\Enums\JobOffers\OfferStatus;
use App\Models\Applications\Application;
use App\Queries\AtsPipeline\PipelineQuery;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\JobOffers\OfferLifecycle;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Collection;

final readonly class PipelineAvailability
{
    public function __construct(private PipelineQuery $pipeline, private RecruitmentOffers $offers) {}

    public function board(RecruitmentScope $scope, array $filters): array
    {
        $board = $this->pipeline->board($scope, $filters);
        $canMove = $board['can_move_cards'];
        $statuses = $canMove ? $this->offers->latestStatuses($scope->company->id, $board['page']->getCollection()->modelKeys()) : [];

        foreach ($board['cards'] as $current => $applications) {
            foreach ($applications as $application) {
                $offer = $statuses[$application->id] ?? null;
                $application->setAttribute('allowed_stage_keys', $canMove ? $this->allowed($application, $current, $board['stages'], $offer) : []);
            }
        }

        return $board;
    }

    public function details(RecruitmentScope $scope, int $id): array
    {
        $details = $this->pipeline->details($scope, $id);
        $application = $details['application'];
        $stages = RecruitmentStage::forCompany($scope->company->id);
        $current = RecruitmentStage::boardKey($application, $stages);
        $offers = $details['can_manage'] && RecruitmentStage::allowsManualMove($application)
            ? $this->offers->latestStatuses($scope->company->id, [$application->id]) : [];

        return [...$details, 'stages' => $stages, 'current_stage' => $stages->firstWhere('key', $current) ?? [
            'key' => $current,
            'name' => $current === RecruitmentStage::WITHDRAWN_COLUMN ? __('enums.application_status.withdrawn.label') : $current,
            'public_status' => $current === RecruitmentStage::WITHDRAWN_COLUMN ? ApplicationStatus::Withdrawn : $application->recruitmentStatus(),
        ], 'allowed_stage_keys' => $details['can_manage'] ? $this->allowed($application, $current, $stages, $offers[$application->id] ?? null) : []];
    }

    private function allowed(Application $application, string $current, Collection $stages, ?OfferStatus $offer): array
    {
        if (! RecruitmentStage::allowsManualMove($application)) {
            return [];
        }

        return $stages->filter(function (array $stage) use ($application, $current, $offer): bool {
            $target = $stage['public_status'] ?? $application->recruitmentStatus();

            return $stage['key'] !== $current && RecruitmentStage::allowsManualStatus($application, $target)
                && OfferLifecycle::allowsManualStage($offer, $target);
        })->pluck('key')->values()->all();
    }
}
