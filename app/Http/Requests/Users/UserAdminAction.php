<?php

namespace App\Http\Requests\Users;

use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\Cabinet;
use App\Enums\Notifications\NotificationCategory;
use App\Enums\Users\UserAdminOperation;
use App\Services\ContentManagement\RichTextDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class UserAdminAction extends FormRequest
{
    use HasFluentRules;

    private const MESSAGE_LIMIT = 4000;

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
                ->enum(UserAdminOperation::class),
            'reason' => FluentRule::string()
                ->requiredIf('action', UserAdminOperation::Block->value)
                ->nullable()
                ->max(500),
            'role' => FluentRule::string()
                ->requiredIf('action', UserAdminOperation::ChangeRole->value)
                ->nullable()
                ->enum(Cabinet::class),
            'admin_level' => FluentRule::string()
                ->requiredIf('role', Cabinet::Admin->value)
                ->nullable()
                ->enum(AdminLevel::class),
            'title' => FluentRule::string()
                ->requiredIf('action', UserAdminOperation::Notify->value)
                ->nullable()
                ->max(120),
            'message' => FluentRule::string()
                ->when($this->input('message_document') === null, fn ($rule) => $rule->requiredIf('action', UserAdminOperation::Notify->value))
                ->nullable()
                ->max(self::MESSAGE_LIMIT),
            'message_document' => FluentRule::array(['type', 'content'])->nullable()->rule('prohibited_unless:action,'.UserAdminOperation::Notify->value),
            'category' => FluentRule::field()->enum(NotificationCategory::class)->rule('prohibited_unless:action,'.UserAdminOperation::Notify->value),
            'notification_key' => FluentRule::uuid()->nullable()->when($this->usesNotificationKey(), fn ($rule) => $rule->required()),
        ];
    }

    public function operationData(): array
    {
        $data = $this->validated();
        if ($data['action'] !== UserAdminOperation::Notify->value) {
            return $data;
        }

        $data = RichTextDocument::withPlainFields($data, ['message' => self::MESSAGE_LIMIT]);
        if (! isset($data['message'])) {
            throw ValidationException::withMessages([
                'message_document' => __('validation.required', ['attribute' => __('validation.attributes.message')]),
            ]);
        }

        return $data;
    }

    private function usesNotificationKey(): bool
    {
        return $this->input('action') === UserAdminOperation::Notify->value && $this->headers->has('Idempotency-Key');
    }
}
