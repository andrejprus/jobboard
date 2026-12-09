<?php

namespace App\Http\Resources\Jobs;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

final class JobPageMetadata extends JsonResource
{
    public function toArray(Request $request): array
    {
        $job = $this->resource;
        if ($job === null) {
            return ['noIndex' => true];
        }

        return [
            'pageTitle' => $job->title.' · '.config('app.name'),
            'pageDescription' => Str::limit(Str::squish(strip_tags($job->description ?? '')), 157),
            'canonicalUrl' => route('web.jobs.show', ['slug' => $job->slug]),
        ];
    }
}
