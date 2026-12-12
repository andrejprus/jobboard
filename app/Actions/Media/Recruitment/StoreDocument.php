<?php

namespace App\Actions\Media\Recruitment;

use App\Enums\Media\DocumentPurpose;
use App\Enums\Media\DocumentSubject;
use App\Models\Media\RecruitmentDocument;
use App\Models\Users\User;
use App\Policies\Media\RecruitmentDocumentPolicy;
use App\Queries\Media\Recruitment\DocumentAccess;
use App\Queries\Media\Recruitment\RecruitmentDocuments;
use App\Services\Media\Recruitment\DocumentContent;
use App\Services\Media\Recruitment\DocumentFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final readonly class StoreDocument
{
    public function __construct(
        private DocumentAccess $access,
        private RecruitmentDocuments $documents,
        private RecruitmentDocumentPolicy $policy,
    ) {}

    public function execute(User $actor, DocumentSubject $subject, int $owner, ?int $companyId, DocumentContent $content): RecruitmentDocument
    {
        $path = null;
        try {
            return DB::transaction(function () use ($actor, $subject, $owner, $companyId, $content, &$path): RecruitmentDocument {
                $scope = $this->access->resolve($actor, $subject, $owner, $companyId, lock: true);
                abort_unless($this->policy->create($actor, $scope, $content->purpose), 403);
                if ($content->sampleKey !== null) {
                    abort_unless(app()->environment('local', 'testing') && $actor->is_demo, 403);
                }
                abort_unless($content->mime === DocumentContent::PDF || ($content->sampleKey !== null && $content->purpose === DocumentPurpose::Report
                    && isset(DocumentContent::EXTENSIONS[$content->mime])), 422);
                $checksum = hash('sha256', $content->bytes);
                $query = $this->documents->query($scope)->withTrashed()->where('purpose', $content->purpose);
                $existing = ($content->sampleKey === null
                    ? $query->where('sha256', $checksum)
                    : $query->where('sample_key', $content->sampleKey))->lockForUpdate()->first();
                if ($existing) {
                    abort_if($existing->trashed() || $existing->sample_key !== $content->sampleKey
                        || ($existing->name !== $content->name && $content->sampleKey === null), 409);
                    if (DocumentFiles::valid($scope, $existing)) {
                        return $this->documents->present($actor, $scope, $existing);
                    }
                    if (DocumentFiles::belongsTo($scope, $existing)) {
                        $retired = $existing->path;
                        DB::afterCommit(fn () => Storage::disk('local')->delete($retired));
                    }
                }
                $item = $existing ?? new RecruitmentDocument;
                $item->subject()->associate($scope->owner);
                $path = DocumentFiles::path($scope, $content->mime);
                $item->forceFill([
                    ...$scope->binding(),
                    'name' => $existing->name ?? $content->name,
                    'purpose' => $content->purpose,
                    'uploaded_by' => $existing->uploaded_by ?? $actor->id,
                    'sample_key' => $content->sampleKey,
                    'mime' => $content->mime,
                    'path' => $path,
                    'size_bytes' => strlen($content->bytes),
                    'sha256' => $checksum,
                ]);
                abort_unless(Storage::disk('local')->put($path, $content->bytes, 'private')
                    && DocumentFiles::valid($scope, $item), 503, __('errors.document_store_failed'));
                $item->save();

                return $this->documents->present($actor, $scope, $item);
            });
        } catch (Throwable $error) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }
}
