<?php

namespace App\Http\Requests\ContentManagement;

use App\Data\ContentManagement\ContactDetails;
use App\Enums\ContentManagement\ContactMessageCategory;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SendContactMessageRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        $extended = $this->hasAny(['form_version', 'category', 'subject', 'privacy_accepted']);

        return [
            'name' => Fields::text($extended ? 150 : 120)->required(),
            'email' => Fields::email(254)->rfcCompliant()->required(),
            'message' => Fields::text($extended ? 10_000 : 4000)->required()->min($extended ? 10 : 1),
            'form_version' => FluentRule::integer()->in([2])->sometimes(),
            'category' => FluentRule::enum(ContactMessageCategory::class)->requiredIf($extended),
            'subject' => Fields::text(200)->requiredIf($extended),
            'privacy_accepted' => FluentRule::accepted()->when(! $extended, fn ($rule) => $rule->sometimes()),
            'contact_website' => FluentRule::field()->prohibited(),
        ];
    }

    public function details(): ContactDetails
    {
        $data = $this->safe();

        return new ContactDetails(
            $data->string('name')->toString(), $data->string('email')->toString(), $data->string('message')->toString(),
            ContactMessageCategory::tryFrom($data->string('category')->toString()), $data->input('subject'), $data->boolean('privacy_accepted'),
        );
    }
}
