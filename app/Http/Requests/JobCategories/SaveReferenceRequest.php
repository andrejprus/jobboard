<?php

namespace App\Http\Requests\JobCategories;

use App\Models\Skills\SkillSynonym;
use App\Rules\Fields;
use App\Services\ContentManagement\RichTextDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

abstract class SaveReferenceRequest extends FormRequest
{
    use HasFluentRules;

    private const DESCRIPTION_LIMIT = 2000;

    public function rules(): array
    {
        return [
            'labels' => FluentRule::array()->sometimes()->max(30)->each(FluentRule::string()->required()->max(150)),
            'description' => FluentRule::string()->nullable()->max(self::DESCRIPTION_LIMIT),
            'description_labels' => FluentRule::array()->sometimes()->max(30)->each(Fields::text(self::DESCRIPTION_LIMIT)->required()),
            'description_document' => FluentRule::array(['type', 'content'])->nullable(),
            'sort_order' => FluentRule::integer()->sometimes()->min(0)->max(100000),
            'parent_id' => Fields::id()->nullable(),
            'active' => FluentRule::boolean()->sometimes(),
            'synonyms' => $this->route('kind') === 'skills'
                ? FluentRule::list()->sometimes()->max(SkillSynonym::MAXIMUM_PER_SKILL)
                    ->each(Fields::text(SkillSynonym::MAXIMUM_LENGTH)->required()->rule('distinct:ignore_case'))
                : FluentRule::field()->rule('missing'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $synonyms = $this->input('synonyms');
        if (is_array($synonyms)) {
            $this->merge(['synonyms' => array_map(static fn ($name) => is_string($name) ? Str::squish($name) : $name, $synonyms)]);
        }
    }

    public function referenceData(): array
    {
        return RichTextDocument::withPlainFields($this->validated(), ['description' => self::DESCRIPTION_LIMIT]);
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $data = $validator->validated();
            foreach (['labels', 'description_labels'] as $field) {
                foreach (array_keys($data[$field] ?? []) as $locale) {
                    if (! preg_match(Fields::LOCALE_PATTERN, (string) $locale)) {
                        $validator->errors()->add($field, __('admin_validation.label_language_code'));
                        break;
                    }
                }
            }
        }];
    }
}
