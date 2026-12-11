<?php

namespace App\Http\Requests\Avatars\Admin;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SyncAvatarCatalogRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['dry_run' => FluentRule::boolean()->required()];
    }

    public function attributes(): array
    {
        return ['dry_run' => __('avatar_media.dry_run')];
    }
}
