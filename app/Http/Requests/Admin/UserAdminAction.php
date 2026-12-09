<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class UserAdminAction extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'action' => FluentRule::field()
                ->required()
                ->rule('in:block,unblock,role,revoke_sessions,notify'),
            'reason' => FluentRule::string()
                ->requiredIf('action', 'block')
                ->nullable()
                ->max(500),
            'role' => FluentRule::string()
                ->requiredIf('action', 'role')
                ->nullable()
                ->in(['candidate', 'employer', 'admin']),
            'admin_level' => FluentRule::string()
                ->requiredIf('role', 'admin')
                ->nullable()
                ->in(['owner', 'moderator', 'technical', 'analyst']),
            'title' => FluentRule::string()
                ->requiredIf('action', 'notify')
                ->nullable()
                ->max(120),
            'message' => FluentRule::string()
                ->requiredIf('action', 'notify')
                ->nullable()
                ->max(4000),
        ];
    }
}
