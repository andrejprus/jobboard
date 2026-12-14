<?php

namespace App\Http\Requests\JobCategories;

use App\Models\Geography\Country;
use App\Models\Skills\SkillSynonym;
use App\Rules\Fields;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\Icons\LucideIconCatalog;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

abstract class SaveReferenceRequest extends FormRequest
{
    use HasFluentRules;

    private const LABEL_LIMIT = 256;

    private const DESCRIPTION_LIMIT = 3000;

    public function rules(): array
    {
        return [
            'labels' => FluentRule::array()->sometimes(),
            'labels.*' => Fields::text(self::LABEL_LIMIT)->required(),
            'description' => FluentRule::string()->nullable()->max(self::DESCRIPTION_LIMIT),
            'description_labels' => FluentRule::array()->sometimes(),
            'description_labels.*' => Fields::text(self::DESCRIPTION_LIMIT)->required(),
            'description_document' => FluentRule::array(['type', 'content'])->nullable(),
            'sort_order' => FluentRule::integer()->sometimes()->min(0)->max(100000),
            'parent_id' => Fields::id()->nullable(),
            'country_id' => $this->route('kind') === 'legal_forms'
                ? Fields::id()->required()->exists(Country::class, 'id')
                : FluentRule::field()->rule('missing'),
            'active' => FluentRule::boolean()->sometimes(),
            'icon_code' => ReferenceCatalog::supportsIcons($this->route('kind'))
                ? FluentRule::string()->sometimes()->nullable()->max(120)->rule(function (string $attribute, mixed $value, Closure $fail): void {
                    $entry = $this->route('entry');
                    $current = $entry === null ? null : app(ReferenceCatalog::class)->find((string) $this->route('kind'), (int) $entry);
                    if (! is_string($value) || ! LucideIconCatalog::selectable($value, $current->icon_code ?? null)) {
                        $fail('validation.in')->translate();
                    }
                })
                : FluentRule::field()->rule('missing'),
            'synonyms' => $this->route('kind') === 'skills'
                ? FluentRule::list()->sometimes()->children([
                    '*' => Fields::text(SkillSynonym::MAXIMUM_LENGTH)->required()->rule('distinct:ignore_case'),
                ])
                : FluentRule::field()->rule('missing'),
        ];
    }

    public function attributes(): array
    {
        return ['icon_code' => __('icons.reference')];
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
