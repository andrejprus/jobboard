<?php

namespace App\Http\Requests\Administration;

use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SensitiveAccessRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'justification' => FluentRule::string()->required()
                ->min(AuditLogger::MIN_JUSTIFICATION_LENGTH)->max(AuditLogger::MAX_JUSTIFICATION_LENGTH),
        ];
    }
}
