<?php

namespace App\Http\Requests\Avatars\Admin;

use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;

final class AvatarAssignmentsRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'q' => Fields::text(120)->nullable(),
            'status' => Fields::text(10)->sometimes()->in(['assigned', 'unassigned']),
            'per_page' => Fields::perPage()->sometimes(),
        ];
    }

    public function pageSize(): int
    {
        return $this->safe()->integer('per_page', 20);
    }
}
