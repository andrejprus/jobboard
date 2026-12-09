<?php

namespace App\Http\Requests\Jobs;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class JobActionRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'company_id' => Fields::id()->nullable(),
            'action' => FluentRule::field()->required()->in(['publish', 'pause', 'extend', 'close', 'archive', 'copy']),
            'expires_at' => FluentRule::date()->nullable()->requiredIf('action', 'extend')->after('now'),
        ];
    }
}
