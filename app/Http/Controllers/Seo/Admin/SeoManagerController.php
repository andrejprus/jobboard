<?php

namespace App\Http\Controllers\Seo\Admin;

use App\Actions\Seo\Admin\ChangeSeoLandingPublication;
use App\Actions\Seo\Admin\DeleteSeoDocument;
use App\Actions\Seo\Admin\ListSeoDocuments;
use App\Actions\Seo\Admin\SaveSeoDocument;
use App\Http\Requests\Seo\SeoDocumentRequest;
use App\Http\Requests\Seo\SeoListRequest;
use App\Http\Requests\Seo\SeoVersionRequest;
use App\Http\Resources\Seo\SeoDocumentResource;
use App\Http\Resources\Seo\SeoPreviewResource;
use App\Services\Seo\SeoConfiguration;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class SeoManagerController
{
    public function index(SeoListRequest $request, string $section, ListSeoDocuments $list): AnonymousResourceCollection
    {
        $documents = $list(
            $section, $request->validated('locale'), $request->validated('q'),
            $request->validated('section'), $request->pageNumber(), $request->validated('check'),
        );

        return SeoDocumentResource::collection($documents->appends($request->validated()));
    }

    public function store(SeoDocumentRequest $request, string $section, SaveSeoDocument $save): SeoDocumentResource
    {
        return new SeoDocumentResource($save($request->user(), $section, $request->validated(), null, null));
    }

    public function update(SeoDocumentRequest $request, string $section, int $id, SaveSeoDocument $save): SeoDocumentResource
    {
        return new SeoDocumentResource($save($request->user(), $section, $request->validated(), $id, $request->safe()->integer('version')));
    }

    public function destroy(SeoVersionRequest $request, string $section, int $id, DeleteSeoDocument $delete): Response
    {
        $delete($request->user(), $section, $id, $request->safe()->integer('version'));

        return response()->noContent();
    }

    public function publication(SeoVersionRequest $request, int $id, string $operation, ChangeSeoLandingPublication $change): SeoDocumentResource
    {
        return new SeoDocumentResource($change($request->user(), $id, $request->safe()->integer('version'), $operation === 'publish'));
    }

    public function preview(SeoDocumentRequest $request, string $section): SeoPreviewResource
    {
        $data = $request->validated();
        if ($section === 'templates') {
            $data = SeoConfiguration::renderTemplate($data, $request->validated('context', []));
        }

        return new SeoPreviewResource($data);
    }
}
