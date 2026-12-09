<?php

namespace App\Http\Requests\Chat;

use App\Models\Conversation;
use App\Support\Chat\ChatAccess;
use App\Support\Chat\ChatAttachmentUpload;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SendChatMessage extends FormRequest
{
    protected $stopOnFirstFailure = true;

    public static function nonce(): array
    {
        return ['nullable', 'string', 'regex:/^[A-Za-z0-9._:-]{1,64}$/D'];
    }

    public function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:10000'],
            'content' => ['nullable', 'string', 'max:10000'],
            'attachments' => ['nullable', 'array', 'list', 'max:5'],
            'attachments.*' => ['bail', 'required', 'file', 'max:'.ChatAttachmentUpload::MAX_KIBIBYTES, new ChatAttachmentUpload],
            'client_nonce' => self::nonce(),
        ];
    }

    public function authorize(): bool
    {
        $conversation = $this->route('conversation');
        if (! $conversation instanceof Conversation) {
            return false;
        }
        ChatAccess::require($this, $conversation);

        return true;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($this->filled('body') && $this->filled('content') && $this->input('body') !== $this->input('content')) {
                $validator->errors()->add('body', 'Use a single message body.');
            }
            if (! $this->filled('body') && ! $this->filled('content') && ! $this->hasFile('attachments')) {
                $validator->errors()->add($this->is('api/conversations/*') ? 'content' : 'body', 'Write a message or attach a file.');
            }
        }];
    }
}
