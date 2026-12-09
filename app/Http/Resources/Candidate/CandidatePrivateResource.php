<?php

namespace App\Http\Resources\Candidate;

use App\Support\Candidates\ProfileAssets;
use App\Support\Candidates\ProfileInput;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CandidatePrivateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = ProfileInput::profileProjection($this->resource['profile']);
        if ($avatar = ProfileAssets::avatarUrl($this->resource['profile'], $this->resource['user']->id, 'candidate')) {
            $data['avatar'] = $avatar;
        }

        return [
            'id' => $this->resource['user']->id,
            'name' => $this->resource['user']->name,
            'email' => $this->resource['user']->email,
            'profile' => $data ?: new \stdClass,
            'completion' => $this->resource['completion'],
            'skills' => $this->resource['skills'],
        ];
    }
}
