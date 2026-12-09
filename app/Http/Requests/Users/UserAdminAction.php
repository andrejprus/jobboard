<?php

namespace App\Http\Requests\Users;

use App\Enums\Users\UserAdminOperation;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class UserAdminAction extends FormRequest
{
    use HasFluentRules;

    protected function prepareForValidation(): void
    {
        $keys = $this->usesNotificationKey() ? $this->headers->all('Idempotency-Key') : [];
        $this->merge(['notification_key' => count($keys) > 1 ? $keys : ($keys[0] ?? null)]);
    }

    public function rules(): array
    {
        return [
            'action' => FluentRule::field()
                ->required()
                ->in(array_column(UserAdminOperation::cases(), 'value')),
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
            'notification_key' => FluentRule::uuid()->nullable()->when($this->usesNotificationKey(), fn ($rule) => $rule->required()),
        ];
    }

    private function usesNotificationKey(): bool
    {
        return $this->input('action') === UserAdminOperation::Notify->value && $this->headers->has('Idempotency-Key');
    }
}
