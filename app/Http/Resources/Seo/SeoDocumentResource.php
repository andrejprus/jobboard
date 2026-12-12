<?php

namespace App\Http\Resources\Seo;

use App\Http\Resources\Support\ApiDate;
use App\Models\Seo\SeoAuditResult;
use App\Models\Seo\SeoLandingPage;
use App\Models\Seo\SeoMetadata;
use App\Models\Seo\SeoRedirect;
use App\Models\Seo\SeoRevision;
use App\Models\Seo\SeoSetting;
use App\Models\Seo\SeoTemplate;
use App\Services\Seo\SeoConfiguration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class SeoDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $document = $this->resource;
        $fields = match (true) {
            $document instanceof SeoSetting => [
                'locale' => $document->locale,
                ...array_fill_keys(SeoConfiguration::SETTINGS_FLAGS, true),
                ...Arr::only($document->data, SeoConfiguration::SETTINGS_FIELDS),
            ],
            $document instanceof SeoTemplate => [
                'locale' => $document->locale, 'type' => $document->type,
                ...Arr::only($document->data, SeoConfiguration::TEMPLATE_FIELDS),
            ],
            $document instanceof SeoMetadata => [
                'locale' => $document->locale, 'path' => $document->path,
                ...Arr::only($document->data, SeoConfiguration::METADATA_FIELDS),
            ],
            $document instanceof SeoLandingPage => [
                ...$document->only(['locale', 'slug', ...SeoConfiguration::LANDING_CONTENT, 'approved', 'indexable', 'published_indexable']),
                'published_at' => ApiDate::iso($document->published_at),
            ],
            $document instanceof SeoRedirect => $document->only(['source_path', 'target_path', 'status', 'enabled']),
            $document instanceof SeoRevision => [
                ...$document->only(['section', 'record_id', 'actor_id', 'operation', 'changes']),
                'created_at' => ApiDate::iso($document->created_at),
            ],
            $document instanceof SeoAuditResult => [
                ...$document->only(['check', 'path', 'status', 'context']),
                'checked_at' => ApiDate::iso($document->checked_at),
            ],
            default => throw new \UnexpectedValueException('Unsupported SEO document model.'),
        };

        return ['id' => $document->getKey(), ...$fields,
            'version' => $this->when(isset($document->version), fn () => $document->version)];
    }
}
