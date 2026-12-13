<?php

namespace App\Actions\Moderation;

use App\Enums\Moderation\ReportTarget;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Message;
use App\Models\Moderation\Report;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Support\Facades\Gate;

final class FileReport
{
    public function run(User $actor, array $data): Report
    {
        $target = match (ReportTarget::from($data['target_type'])) {
            ReportTarget::Job => JobListing::query()->publiclyVisible()->findOrFail($data['target_id']),
            ReportTarget::Company => Company::query()->findOrFail($data['target_id']),
            ReportTarget::Candidate => CandidateVisibility::query($this->reportingCompany($actor, $data))
                ->findOrFail($data['target_id']),
            ReportTarget::Message => $this->participantMessage($actor, $data['target_id']),
            default => throw new \InvalidArgumentException('Unsupported report target.'),
        };
        $report = Report::create([
            'reporter_id' => $actor->id, 'reportable_type' => $target->getMorphClass(), 'reportable_id' => $target->getKey(),
            'reason' => $data['reason'], 'details' => $data['details'] ?? null,
        ]);

        return $report;
    }

    private function reportingCompany(User $actor, array $data): ?Company
    {
        if (! $actor->isEmployer()) {
            return null;
        }

        $company = CompanyAccess::resolve($actor, isset($data['company_id']) ? (int) $data['company_id'] : null);
        abort_unless($company && CompanyAccess::allows($actor, $company, CompanyAccess::CANDIDATES_SEARCH), 403);

        return $company;
    }

    private function participantMessage(User $actor, int $id): Message
    {
        $message = Message::query()->with('conversation.jobListing.company', 'conversation.company')->findOrFail($id);
        abort_unless(Gate::forUser($actor)->allows('view', $message->conversation), 404);

        return $message;
    }
}
