<?php

namespace App\Http\Requests\ContentManagement;

use App\Services\ContentManagement\RichTextDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SavePlatformContentRequest extends FormRequest
{
    use HasFluentRules;

    private const BODY_LIMIT = 20000;

    public function rules(): array
    {
        return [
            'title' => FluentRule::string()->required()->max(150),
            'body' => FluentRule::string()->nullable()->requiredWithout('body_document')->max(self::BODY_LIMIT),
            'body_document' => FluentRule::array(['type', 'content'])->nullable(),
            'published' => FluentRule::boolean()->required(),
        ];
    }

    public function contentData(): array
    {
        $data = $this->validated();
        $data['body_document'] ??= null;

        if ($data['body_document'] !== null) {
            $document = RichTextDocument::document($data['body_document'], 'body_document', self::BODY_LIMIT);
            $body = trim(RichTextDocument::plain($document));
            if ($body === '') {
                $attributes = __('validation.attributes');
                throw ValidationException::withMessages([
                    'body_document' => __('validation.required', ['attribute' => $attributes['body'] ?? 'body']),
                ]);
            }

            $data['body_document'] = $document;
            $data['body'] = $body;
        }

        return $data;
    }
}
