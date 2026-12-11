<?php

namespace App\Http\Requests\Avatars\Admin;

use App\Rules\CandidateProfiles\ValidImageFile;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class UploadAvatarAssetRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['image' => ValidImageFile::rule()->required()];
    }

    public function attributes(): array
    {
        return ['image' => __('avatar_media.image')];
    }
}
