<?php

namespace App\Actions\Verification;

use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Queries\Verification\CompanyVerificationDocuments;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final readonly class StoreCompanyVerificationDocument
{
    public function __construct(private CompanyVerificationDocuments $documents, private AuditLogger $audit) {}

    public function run(User $actor, Company $company, string $source, string $filename, ?string $mime, int $size): object
    {
        $name = str_replace(['/', '\\'], '', $filename);
        $name = preg_replace('/[[:cntrl:]]/u', '', $name) ?: 'verification-document';

        $disk = Storage::disk('local');
        $path = $disk->putFile('company-verification', $source);
        abort_if($path === false, 503, __('admin_validation.verification_storage_unavailable'));

        try {
            return DB::transaction(function () use ($actor, $company, $mime, $size, $name, $path): object {
                $id = DB::table('company_verification_documents')->insertGetId([
                    'company_id' => $company->id,
                    'uploaded_by' => $actor->id,
                    'name' => Str::limit($name, 245, ''),
                    'path' => $path,
                    'mime_type' => $mime ?? 'application/octet-stream',
                    'size_bytes' => $size,
                    'created_at' => now(),
                ]);

                $this->audit->record('company.verification_document_uploaded', $company, ['document_id' => $id]);

                return $this->documents->metadata($company, $id);
            }, 3);
        } catch (Throwable $failure) {
            $disk->delete($path);
            throw $failure;
        }
    }
}
