<?php

namespace App\Queries\Media\Recruitment;

use App\Models\Media\RecruitmentDocument;
use App\Models\Users\User;
use App\Policies\Media\RecruitmentDocumentPolicy;
use App\Services\Media\Recruitment\DocumentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class RecruitmentDocuments
{
    public function __construct(private RecruitmentDocumentPolicy $policy) {}

    /** @return Builder<RecruitmentDocument> */
    public function query(DocumentScope $scope): Builder
    {
        return RecruitmentDocument::query()->whereMorphedTo('subject', $scope->owner)->where($scope->binding())
            ->whereIn('purpose', $scope->visible)
            ->when(! app()->environment('local', 'testing'), fn (Builder $documents) => $documents->whereNull('sample_key'));
    }

    /** @return LengthAwarePaginator<int, RecruitmentDocument> */
    public function page(?User $actor, DocumentScope $scope, int $page): LengthAwarePaginator
    {
        return $this->query($scope)->latest('id')->paginate(12, page: $page)
            ->through(fn (RecruitmentDocument $item) => $this->present($actor, $scope, $item));
    }

    public function find(?User $actor, DocumentScope $scope, int $document, bool $lock = false): RecruitmentDocument
    {
        $item = $this->query($scope)->lock($lock ?: null)->findOrFail($document);
        abort_unless($this->policy->view($actor, $item, $scope), 404);

        return $item;
    }

    public function present(?User $actor, DocumentScope $scope, RecruitmentDocument $item): RecruitmentDocument
    {
        abort_unless($this->policy->view($actor, $item, $scope), 404);
        $parameters = ['owner' => $scope->owner->getKey(), 'document' => $item->id];
        $url = $actor === null
            ? route('audience.public.recruitment-documents.download', $parameters, false)
            : route('auth.recruitment-documents.download', [
                'subject' => $scope->subject->value,
                ...$parameters,
                ...($actor->isEmployer() ? ['company_id' => $scope->companyId] : []),
            ], false);

        return $item->setAttribute('download_url', $url)
            ->setAttribute('can_update', $actor && $this->policy->update($actor, $item, $scope))
            ->setAttribute('can_delete', $actor && $this->policy->delete($actor, $item, $scope));
    }
}
