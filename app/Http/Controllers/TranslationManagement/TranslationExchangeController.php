<?php

namespace App\Http\Controllers\TranslationManagement;

use App\Enums\TranslationManagement\TranslationExchangeFormat;
use App\Http\Requests\TranslationManagement\ExportTranslationExchangeRequest;
use App\Http\Requests\TranslationManagement\ImportTranslationExchangeRequest;
use App\Http\Resources\TranslationManagement\TranslationImportResource;
use App\Services\TranslationManagement\TranslationExchange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;

final class TranslationExchangeController
{
    public function import(ImportTranslationExchangeRequest $request, TranslationExchange $exchange): JsonResponse
    {
        $result = $exchange->import(
            $request->user(),
            $request->validated('locale'),
            TranslationExchangeFormat::from($request->validated('format')),
            $request->validated('file')->getPathname(),
            $request->safe()->boolean('dry_run'),
            $request->validated('key_column'),
            $request->validated('text_column'),
        );

        return (new TranslationImportResource($result))->response()->header('Cache-Control', 'private, no-store');
    }

    public function export(ExportTranslationExchangeRequest $request, TranslationExchange $exchange): Response
    {
        $locale = $request->validated('locale');
        $format = TranslationExchangeFormat::from($request->validated('format'));
        $page = $request->validated('page') === null ? null : $request->pageNumber();
        $result = $exchange->export($request->user(), $locale, $format, $request->validated('group'), $page);
        $headers = [
            'Content-Type' => $format->contentType(),
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', 'translations-'.$locale.'.'.$format->value),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($page !== null) {
            $headers['X-Translation-Page'] = (string) $page;
            $headers['X-Translation-Pages'] = (string) $result['pages'];
        }

        return response($result['contents'], 200, $headers);
    }
}
