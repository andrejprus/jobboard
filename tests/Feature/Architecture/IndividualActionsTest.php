<?php

namespace Tests\Feature\Architecture;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

final class IndividualActionsTest extends TestCase
{
    /** @var array<string, list<string>> */
    private const OPERATIONS = [
        'Applications' => ['SubmitApplication'],
        'CandidateProfiles' => ['CreateCandidateProfile', 'UpdateCareerProfile'],
        'Candidates' => ['MatchCandidates', 'ModerateCandidate'],
        'Companies' => ['CreateCompany', 'VerifyCompany'],
        'CompanyTeams' => ['InviteTeamMember', 'ChangeTeamMemberRole'],
        'Identity' => ['RegisterUser'],
        'Interviews' => ['ScheduleInterview', 'RescheduleInterview', 'CancelInterview'],
        'JobOffers' => ['WithdrawApplication', 'MoveApplicationStage', 'CreateRecruitmentOffer'],
        'Jobs' => [
            'CreateJob', 'UpdateJob', 'PublishJob', 'PublishJobForm', 'CopyJob', 'CopyJobToDraft',
            'PauseJob', 'ExtendJob', 'CloseJob', 'ArchiveJob', 'ModerateJob',
        ],
        'Messaging' => ['SendMessage'],
        'Notifications' => ['SendCabinetNotification'],
        'Resumes' => ['UploadResume', 'AddResumeVersion'],
        'TalentPools' => ['AddCandidateToTalentPool'],
        'Users' => ['BlockUser', 'ExportCandidateData', 'ExportUserCatalog', 'DeleteCandidateAccount'],
    ];

    public function test_required_actions_have_an_individual_typed_entry_point(): void
    {
        foreach (self::OPERATIONS as $module => $operations) {
            foreach ($operations as $operation) {
                $action = new ReflectionClass('App\\Actions\\'.$module.'\\'.$operation);
                $entryPoints = array_values(array_filter($action->getMethods(ReflectionMethod::IS_PUBLIC),
                    static fn (ReflectionMethod $method): bool => ! $method->isConstructor()));

                self::assertCount(1, $entryPoints, $action->name);
                self::assertNotNull($entryPoints[0]->getReturnType(), $action->name);
                foreach ($entryPoints[0]->getParameters() as $parameter) {
                    self::assertNotNull($parameter->getType(), $action->name.'::$'.$parameter->getName());
                }
            }
        }
    }
}
