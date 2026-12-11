<?php

namespace App\Http\Resources\Seo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class SeoPreviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return Arr::only($this->resource, [
            'title', 'description', 'robots', 'canonical_path', 'og_title', 'og_description', 'og_image_path',
            'site_name', 'title_suffix', 'slug', 'summary', 'body', 'search_path', 'source_path', 'target_path', 'status',
            'twitter_title', 'twitter_description', 'twitter_image',
        ]);
    }
}
