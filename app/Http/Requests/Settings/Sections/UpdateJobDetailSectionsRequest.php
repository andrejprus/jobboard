<?php

namespace App\Http\Requests\Settings\Sections;

use App\Support\Settings\Sections\JobDetailSectionLayout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateJobDetailSectionsRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('admin.settings') === true;
    }

    public function rules(): array
    {
        $keys = JobDetailSectionLayout::keys();

        return [
            'revision' => FluentRule::integer(__('platform_sections.fields.revision'), strict: true)
                ->required()->min(0)->max(9_007_199_254_740_991),
            'sections' => FluentRule::list(__('platform_sections.fields.sections'))->required()->exactly(count($keys))->each(
                FluentRule::array(['key', 'visible'], __('platform_sections.fields.section'))->required()->children([
                    'key' => FluentRule::string(__('platform_sections.fields.section'))->required()->in($keys)->distinct('strict'),
                    'visible' => FluentRule::field(__('platform_sections.fields.visibility'))->required()->rule('boolean:strict'),
                ]),
            ),
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach (array_diff(array_keys($this->all()), ['revision', 'sections']) as $field) {
                    $validator->addFailure((string) $field, 'Prohibited');
                }
            },
        ];
    }

    public function layout(): JobDetailSectionLayout
    {
        return JobDetailSectionLayout::resolve($this->validated('revision'), $this->validated('sections'));
    }
}
