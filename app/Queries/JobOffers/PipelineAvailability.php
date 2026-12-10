<?php

namespace App\Queries\JobOffers;

use App\Queries\AtsPipeline\PipelineQuery;
use App\Services\JobOffers\OfferLifecycle;
use App\Services\Recruitment\RecruitmentScope;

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
                $status = $application->recruitmentStatus();
                $offer = $statuses[$application->id] ?? null;
                $application->setAttribute('allowed_stage_keys', $canMove ? $board['stages']
                    ->filter(fn (array $stage) => $stage['key'] !== $current && OfferLifecycle::allowsManualStage($offer, $stage['public_status'] ?? $status))
                    ->pluck('key')->values()->all() : []);
            }
        }

        return $board;
    }
}
