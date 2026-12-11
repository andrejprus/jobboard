<?php

namespace App\Actions\Verification;

use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Models\Verification\CompanyVerificationDocument;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final readonly class StoreCompanyVerificationDocument
{
    public function __construct(private AuditLogger $audit) {}

    public function run(User $actor, Company $company, string $source, string $filename, ?string $mime, int $size): CompanyVerificationDocument
    {
        $name = str_replace(['/', '\\'], '', $filename);
        $name = preg_replace('/[[:cntrl:]]/u', '', $name) ?: 'verification-document';

        $disk = Storage::disk('local');
        $path = $disk->putFile('company-verification', $source);
        abort_if($path === false, 503, __('admin_validation.verification_storage_unavailable'));

        try {
            return DB::transaction(function () use ($actor, $company, $mime, $size, $name, $path): CompanyVerificationDocument {
                $document = $company->verificationDocuments()->create([
                    'uploaded_by' => $actor->id,
                    'name' => Str::limit($name, 245, ''),
                    'path' => $path,
                    'mime_type' => $mime ?? 'application/octet-stream',
                    'size_bytes' => $size,
                    'created_at' => now(),
                ]);

                $this->audit->record('company.verification_document_uploaded', $company, ['document_id' => $document->id]);

                return $document;
            }, 3);
        } catch (Throwable $failure) {
            $disk->delete($path);
            throw $failure;
        }
    }
}
