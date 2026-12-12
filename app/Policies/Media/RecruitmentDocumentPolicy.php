<?php

namespace App\Policies\Media;

use App\Enums\Media\DocumentPurpose;
use App\Enums\Media\DocumentSubject;
use App\Models\Media\RecruitmentDocument;
use App\Models\Users\User;
use App\Queries\Media\Recruitment\DocumentAccess;
use App\Services\Media\Recruitment\DocumentScope;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final readonly class RecruitmentDocumentPolicy
{
    public function __construct(private DocumentAccess $access) {}

    public function view(?User $actor, RecruitmentDocument $document, ?DocumentScope $scope = null): bool
    {
        $scope ??= $this->resolve($actor, $document);
        if ($scope === null) {
            return false;
        }
        foreach ($scope->binding() as $key => $value) {
            if ($document->getAttribute($key) !== $value) {
                return false;
            }
        }

        return $scope->actorId === $actor?->id
            && $document->subject_type === $scope->owner->getMorphClass()
            && $document->subject_id === $scope->owner->getKey()
            && in_array($document->purpose, $scope->visible, true)
            && ! $document->trashed()
            && ($document->sample_key === null || app()->environment('local', 'testing'))
            && ($actor !== null
                ? ! $actor->isBlocked()
                : $scope->subject === DocumentSubject::Job && in_array($document->purpose, DocumentPurpose::PUBLIC_JOB, true));
    }

    public function create(User $actor, ?DocumentScope $scope = null, ?DocumentPurpose $purpose = null): bool
    {
        return $actor->exists && ! $actor->isBlocked() && $scope !== null
            && $scope->actorId === $actor->id && in_array($purpose, $scope->writable, true);
    }

    public function update(User $actor, RecruitmentDocument $document, ?DocumentScope $scope = null): bool
    {
        $scope ??= $this->resolve($actor, $document);

        return $scope !== null && $this->view($actor, $document, $scope) && $this->create($actor, $scope, $document->purpose);
    }

    public function delete(User $actor, RecruitmentDocument $document, ?DocumentScope $scope = null): bool
    {
        return $this->update($actor, $document, $scope);
    }

    // Laravel Gate can be used without a preloaded list context. Resolve the
    // owner from the allowed morph map and apply the same live restrictions.
    private function resolve(?User $actor, RecruitmentDocument $document): ?DocumentScope
    {
        if (! $document->exists) {
            return null;
        }
        $subject = DocumentSubject::forMorph($document->subject_type);
        if ($subject === null) {
            return null;
        }
        try {
            if ($actor === null) {
                return $subject === DocumentSubject::Job ? $this->access->published($document->subject_id) : null;
            }

            return $this->access->resolve($actor, $subject, $document->subject_id, $actor->isEmployer() ? $document->company_id : null);
        } catch (ModelNotFoundException) {
            return null;
        } catch (HttpExceptionInterface $error) {
            if (! in_array($error->getStatusCode(), [403, 404], true)) {
                throw $error;
            }

            return null;
        }
    }
}
