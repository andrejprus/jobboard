<?php

namespace App\Http\Requests\Applications;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use SanderMuller\FluentValidation\HasFluentRules;

final class ApplicationResumeRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        Gate::authorize('download', $this->route('application'));

        return true;
    }

    public function rules(): array
    {
        return [
            'company_id' => Fields::id()->sometimes(),
        ];
    }
}
