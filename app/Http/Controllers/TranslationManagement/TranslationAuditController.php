<?php

namespace App\Http\Controllers\TranslationManagement;

use App\Enums\TranslationManagement\TranslationDomain;
use App\Http\Requests\TranslationManagement\TranslationAuditRequest;
use App\Http\Resources\TranslationManagement\TranslationAuditResource;
use App\Queries\TranslationManagement\TranslationAuditQuery;
use Illuminate\Http\JsonResponse;

final class TranslationAuditController
{
    public function __invoke(TranslationAuditRequest $request, TranslationAuditQuery $query): JsonResponse
    {
        $domain = $request->validated('domain');

        return (new TranslationAuditResource($query->handle(
            $request->user(),
            $request->validated('locale'),
            $domain === null ? null : TranslationDomain::from($domain),
        )))->response()->header('Cache-Control', 'private, no-store');
    }
}
