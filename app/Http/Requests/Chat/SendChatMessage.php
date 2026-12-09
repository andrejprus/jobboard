<?php

namespace App\Http\Requests\Chat;

use SanderMuller\FluentValidation\FluentRule;
use App\Support\Chat\ChatAttachmentUpload;
use Illuminate\Validation\Validator;

class SendChatMessage extends ConversationRequest
{
    protected $stopOnFirstFailure = true;

    public static function nonce(): array
    {
        return ['nullable', 'string', 'regex:/^[A-Za-z0-9._:-]{1,64}$/D'];
    }

    public function rules(): array
    {
        return [
            'body' => FluentRule::string()
                ->nullable()
                ->max(10000),
            'content' => FluentRule::string()
                ->nullable()
                ->max(10000),
            'attachments' => FluentRule::list()
                ->nullable()
                ->max(5)
                ->each(FluentRule::file()
                    ->bail()
                    ->required()
                    ->rule('max:' . ChatAttachmentUpload::MAX_KIBIBYTES)
                    ->rule(new ChatAttachmentUpload())),
            'client_nonce' => self::nonce(),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($this->filled('body') && $this->filled('content') && $this->input('body') !== $this->input('content')) {
                $validator->errors()->add('body', __('jobboard_validation.single_message_body'));
            }
            if (! $this->filled('body') && ! $this->filled('content') && ! $this->hasFile('attachments')) {
                $validator->errors()->add($this->is('api/conversations/*') ? 'content' : 'body', __('jobboard_validation.message_or_file'));
            }
        }];
    }
}
