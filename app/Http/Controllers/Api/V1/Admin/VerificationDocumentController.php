<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\SensitiveAccessRequest;
use App\Http\Requests\Admin\StoreVerificationDocumentRequest;
use App\Models\Company;
use App\Support\Audit\AuditLogger;
use App\Support\Companies\CompanyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class VerificationDocumentController
{
    public function companyIndex(Request $request, Company $company): JsonResponse
    {
        abort_unless(CompanyAccess::allows($request->user(), $company, CompanyAccess::COMPANY_MANAGE), 403);

        return response()->json(['data' => DB::table('company_verification_documents')->where('company_id', $company->id)
            ->latest('id')->limit(50)->get(['id', 'name', 'mime_type', 'size_bytes', 'created_at'])]);
    }

    public function companyStore(StoreVerificationDocumentRequest $request, Company $company, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        $file = $data['document'];
        $name = str_replace(['/', '\\'], '', $file->getClientOriginalName());
        $name = preg_replace('/[[:cntrl:]]/u', '', $name) ?: 'verification-document';
        $path = $file->store('company-verification', ['disk' => 'local']);
        abort_if($path === false, 503, __('admin_validation.verification_storage_unavailable'));

        try {
            $document = DB::transaction(function () use ($request, $company, $file, $name, $path, $audit) {
                $id = DB::table('company_verification_documents')->insertGetId([
                    'company_id' => $company->id, 'uploaded_by' => $request->user()->id,
                    'name' => Str::limit($name, 245, ''),
                    'path' => $path, 'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                    'size_bytes' => $file->getSize(), 'created_at' => now(),
                ]);

                $audit->record('company.verification_document_uploaded', $company, ['document_id' => $id]);

                return DB::table('company_verification_documents')->where('id', $id)->first(['id', 'name', 'mime_type', 'size_bytes', 'created_at']);
            }, 3);
        } catch (Throwable $failure) {
            Storage::disk('local')->delete($path);
            throw $failure;
        }

        return response()->json(['data' => $document], 201);
    }

    public function download(SensitiveAccessRequest $request, Company $company, int $document, AuditLogger $audit): StreamedResponse
    {
        $data = $request->validated();
        $file = DB::table('company_verification_documents')->where(['id' => $document, 'company_id' => $company->id])->first();
        abort_unless($file && Storage::disk('local')->exists($file->path), 404);

        $audit->recordSensitive('company.verification_document_downloaded', $company, $data['justification'], ['document_id' => $file->id]);

        return Storage::disk('local')->download($file->path, $file->name, ['Content-Type' => $file->mime_type, 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
