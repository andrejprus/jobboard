<?php

namespace App\Actions\Media\Recruitment;

use App\Enums\Media\DocumentSubject;
use App\Models\Users\User;
use App\Policies\Media\RecruitmentDocumentPolicy;
use App\Queries\Media\Recruitment\DocumentAccess;
use App\Queries\Media\Recruitment\RecruitmentDocuments;
use App\Services\Media\Recruitment\DocumentFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final readonly class DeleteDocument
{
    public function __construct(
        private DocumentAccess $access,
        private RecruitmentDocuments $documents,
        private RecruitmentDocumentPolicy $policy,
    ) {}

    public function execute(User $actor, DocumentSubject $subject, int $owner, ?int $companyId, int $document): void
    {
        DB::transaction(function () use ($actor, $subject, $owner, $companyId, $document): void {
            $scope = $this->access->resolve($actor, $subject, $owner, $companyId, lock: true);
            $item = $this->documents->find($actor, $scope, $document, lock: true);
            abort_unless($this->policy->delete($actor, $item, $scope), 403);
            // Keep a tombstone only for samples to preserve manual removal on the next seed.
            $item->sample_key === null ? $item->forceDelete() : $item->delete();
            if (DocumentFiles::belongsTo($scope, $item)) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($item->path));
            }
        }, attempts: 3);
    }
}
