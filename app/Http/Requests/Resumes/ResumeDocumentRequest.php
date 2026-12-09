<?php

namespace App\Http\Requests\Resumes;

use App\Data\Resumes\ResumeDocumentData;
use App\Enums\Resumes\ResumeTemplate;
use App\Rules\Fields;
use App\Rules\Resumes\ResumeFields;
use App\Rules\Resumes\ValidResumeFile;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Resumes\ResumeDocument;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class ResumeDocumentRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('resumes.own') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $keys = $this->headers->all('Idempotency-Key');
        $this->merge(['idempotency_key' => count($keys) > 1 ? $keys : ($keys[0] ?? null)]);
    }

    public function rules(): array
    {
        $formatted = [];
        $content = [
            'name' => Fields::text(150)->requiredWith('content'),
            'headline' => Fields::text(150)->nullable(),
            'contacts' => Fields::text(2000)->nullable(),
        ];
        foreach (ResumeDocument::NARRATIVE_LIMITS as $field => $limit) {
            $content[$field] = Fields::text($limit)->nullable();
            $formatted[$field] = FluentRule::array()->bail()->sometimes()->rule(
                static function (string $attribute, mixed $value, Closure $fail) use ($limit): void {
                    try {
                        RichTextDocument::document($value, $attribute, $limit);
                    } catch (ValidationException $exception) {
                        $fail($exception->errors()[$attribute][0] ?? $exception->getMessage());
                    }
                },
            );
        }
        $content['formatted'] = FluentRule::array(array_keys($formatted))->sometimes()->children($formatted);

        return [
            ...$this->metadata(),
            'file' => FluentRule::file()->bail()->requiredWithout('content')->prohibits('content')
                ->max(10240)->rule(new ValidResumeFile),
            'content' => FluentRule::array(array_keys($content))->requiredWithout('file')->children($content),
            'template' => FluentRule::field()->requiredWith('content')->in(array_column(ResumeTemplate::cases(), 'value')),
            'idempotency_key' => Fields::text(128)->nullable()
                ->when($this->headers->has('Idempotency-Key'), fn ($rule) => $rule->required())
                ->rule('regex:/\A[A-Za-z0-9._:-]+\z/'),
        ];
    }

    public function document(): ResumeDocumentData
    {
        return ResumeDocumentData::fromValidated($this->validated());
    }

    protected function metadata(): array
    {
        return [
            'title' => ResumeFields::title()->prohibited(),
            'language' => ResumeFields::language()->prohibited(),
            'visibility' => ResumeFields::visibility()->prohibited(),
            'is_default' => FluentRule::boolean()->prohibited(),
        ];
    }
}
