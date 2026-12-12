<?php

namespace App\Http\Requests\Notifications;

use App\Enums\Notifications\DigestFrequency;
use App\Enums\Notifications\NotificationCategory;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class NotificationPreferencesRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('settings.own');
    }

    public function rules(): array
    {
        $categories = array_column(NotificationCategory::cases(), 'value');
        $rules = [
            'in_app' => ['sometimes', 'array:'.implode(',', $categories)],
            'email' => $this->user()->isEmployer() ? ['sometimes', 'array:applications'] : ['missing'],
            'search_digest' => FluentRule::enum(DigestFrequency::class)->sometimes(),
            'push' => ['missing'],
        ];
        foreach ($categories as $category) {
            $rules['in_app.'.$category] = FluentRule::boolean()->sometimes();
        }
        if ($this->user()->isEmployer()) {
            $rules['email.applications'] = FluentRule::boolean()->sometimes();
        }

        return $rules;
    }
}
