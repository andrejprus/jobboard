<?php

namespace App\Http\Requests\Messaging;

use App\Data\Messaging\OutgoingMessage;
use App\Rules\Messaging\ValidChatAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;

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
                    ->rule('max:'.ValidChatAttachment::MAX_KIBIBYTES)
                    ->rule(new ValidChatAttachment)),
            'client_nonce' => self::nonce(),
        ];
    }

    /** @return list<array{path: string, name: string, extension: string, size_bytes: int}> */
    public function uploads(): array
    {
        return array_map(fn (UploadedFile $upload) => [
            'path' => $upload->path(),
            'name' => $upload->getClientOriginalName(),
            'extension' => $upload->getClientOriginalExtension(),
            'size_bytes' => $upload->getSize(),
        ], $this->validated('attachments') ?? []);
    }

    public function outgoing(): OutgoingMessage
    {
        $data = $this->validated();

        return new OutgoingMessage($data['body'] ?? $data['content'] ?? '', $this->uploads(), $data['client_nonce'] ?? null);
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
