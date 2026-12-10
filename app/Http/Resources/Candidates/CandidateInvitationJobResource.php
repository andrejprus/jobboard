<?php

namespace App\Http\Resources\Candidates;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CandidateInvitationJobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => (int) $this->id, 'title' => $this->title];
    }
}
