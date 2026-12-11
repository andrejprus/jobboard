<?php

namespace App\Http\Resources\Recruitment;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class ScorecardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $scorecard = $this->resource;

        return [
            'id' => $scorecard['id'],
            'application_id' => $scorecard['application_id'],
            'template_id' => $scorecard['template_id'],
            'ratings' => array_map(
                fn (array $rating) => Arr::only($rating, ['criterion', 'score', 'comment', 'comment_document']),
                $scorecard['ratings'],
            ),
            'created_at' => ApiDate::iso($scorecard['created_at']),
            'author' => $scorecard['author'],
            'author_avatar_url' => $this->whenNotNull($scorecard['author_avatar_url'] ?? null),
            'candidate' => $this->whenNotNull($scorecard['candidate'] ?? null),
            'template' => $scorecard['template'],
        ];
    }
}
