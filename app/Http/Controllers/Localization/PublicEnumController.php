<?php

namespace App\Http\Controllers\Localization;

use App\Enums\Localization\PublicEnumGroup;
use App\Http\Resources\Localization\EnumGroupResource;
use Illuminate\Http\Resources\Json\JsonResource;

final class PublicEnumController
{
    public function index(): JsonResource
    {
        return new JsonResource(array_map(
            static fn (PublicEnumGroup $group): array => ['group' => $group->value],
            PublicEnumGroup::cases(),
        ));
    }

    public function show(PublicEnumGroup $enumGroup): EnumGroupResource
    {
        return new EnumGroupResource($enumGroup);
    }
}
