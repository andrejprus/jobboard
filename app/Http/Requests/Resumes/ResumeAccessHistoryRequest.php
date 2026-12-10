<?php

namespace App\Http\Requests\Resumes;

use App\Http\Requests\Support\FeedCursor;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class ResumeAccessHistoryRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('resumes.own') ?? false;
    }

    public function rules(): array
    {
        return ['cursor' => FeedCursor::rule(['id' => FeedCursor::positiveId(...)])];
    }
}
