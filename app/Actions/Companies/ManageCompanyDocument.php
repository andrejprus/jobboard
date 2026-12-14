<?php

namespace App\Actions\Companies;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyDocument;
use App\Models\Users\User;
use App\Policies\Companies\CompanyDocumentPolicy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class ManageCompanyDocument
{
    public function __construct(private readonly CompanyDocumentPolicy $policy) {}

    public function create(Company $company, User $actor, UploadedFile $file, array $metadata): CompanyDocument
    {
        $path = $file->store('company-documents/'.$company->id, 'local');
        abort_unless(is_string($path), 503, __('errors.document_store_failed'));
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = mb_substr(preg_replace('/[[:cntrl:]]/u', '', $name) ?: 'document', 0, 200);

        try {
            return DB::transaction(fn () => $company->documents()->create([
                ...$metadata, 'uploaded_by' => $actor->id, 'filename' => $name, 'path' => $path,
                'mime' => $file->getMimeType() ?? 'application/octet-stream', 'size_bytes' => $file->getSize(),
            ]), 3);
        } catch (Throwable $failure) {
            Storage::disk('local')->delete($path);
            throw $failure;
        }
    }

    public function update(Company $company, User $actor, int $documentId, array $metadata): CompanyDocument
    {
        return DB::transaction(function () use ($company, $actor, $documentId, $metadata): CompanyDocument {
            $document = $company->documents()->lockForUpdate()->findOrFail($documentId);
            abort_unless($this->policy->manage($actor, $company) && $this->policy->view($actor, $document, $company), 403);
            if (isset($metadata['translations'])) {
                $metadata['translations'] = array_filter(
                    array_replace($document->translations ?? [], $metadata['translations']),
                    static fn (?string $title): bool => $title !== null,
                );
            }
            $document->update($metadata);

            return $document->refresh();
        }, 3);
    }

    public function delete(CompanyDocument $document): void
    {
        DB::transaction(static function () use ($document): void {
            $document->delete();
            DB::afterCommit(fn () => Storage::disk('local')->delete($document->path));
        }, 3);
    }
}
