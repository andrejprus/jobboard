<?php

namespace App\Http\Requests\Avatars\Admin;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class AssignDemoAvatarRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['avatar_asset_id' => Fields::id()->present()->nullable()];
    }

    public function attributes(): array
    {
        return ['avatar_asset_id' => __('avatar_media.image')];
    }
}
