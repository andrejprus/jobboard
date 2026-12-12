<?php

namespace App\Actions\Media\Recruitment;

use App\Enums\Media\DocumentSubject;
use App\Models\Media\RecruitmentDocument;
use App\Models\Users\User;
use App\Policies\Media\RecruitmentDocumentPolicy;
use App\Queries\Media\Recruitment\DocumentAccess;
use App\Queries\Media\Recruitment\RecruitmentDocuments;
use Illuminate\Support\Facades\DB;

final readonly class RenameDocument
{
    public function __construct(
        private DocumentAccess $access,
        private RecruitmentDocuments $documents,
        private RecruitmentDocumentPolicy $policy,
    ) {}

    public function execute(User $actor, DocumentSubject $subject, int $owner, ?int $companyId, int $document, string $name): RecruitmentDocument
    {
        return DB::transaction(function () use ($actor, $subject, $owner, $companyId, $document, $name): RecruitmentDocument {
            $scope = $this->access->resolve($actor, $subject, $owner, $companyId, lock: true);
            $item = $this->documents->find($actor, $scope, $document, lock: true);
            abort_unless($this->policy->update($actor, $item, $scope), 403);
            $item->update(['name' => $name]);

            return $this->documents->present($actor, $scope, $item);
        }, attempts: 3);
    }
}
