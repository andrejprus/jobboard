<?php

namespace App\Http\Resources\Interviews\Employer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class InterviewCalendarDayResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['date' => $this->resource['date'], 'count' => $this->resource['count']];
    }
}
