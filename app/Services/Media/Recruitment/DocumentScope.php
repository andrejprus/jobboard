<?php

namespace App\Services\Media\Recruitment;

use App\Enums\Media\DocumentPurpose;
use App\Enums\Media\DocumentSubject;
use App\Models\Applications\Application;
use Illuminate\Database\Eloquent\Model;

final readonly class DocumentScope
{
    /**
     * @param  list<DocumentPurpose>  $visible
     * @param  list<DocumentPurpose>  $writable
     */
    public function __construct(
        public DocumentSubject $subject,
        public Model $owner,
        public int $companyId,
        public ?int $actorId,
        public array $visible,
        public array $writable = [],
        public ?int $jobId = null,
        public ?Application $application = null,
    ) {}

    /** @return array<string,int|null> */
    public function binding(): array
    {
        return [
            'company_id' => $this->companyId,
            'job_id' => $this->application->job_id ?? $this->jobId,
            'application_id' => $this->application?->id,
            'candidate_id' => $this->application?->user_id,
        ];
    }
}
