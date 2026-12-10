<?php

namespace App\Http\Resources\Interviews\Employer;

use App\Http\Resources\Interviews\InterviewResource;
use Illuminate\Http\Request;

final class InterviewListResource extends InterviewResource
{
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'organizer_id' => $this->organizer_id];
    }
}
