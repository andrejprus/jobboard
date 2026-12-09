<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'resume' => ['required_without:resume_version_id', 'prohibits:resume_version_id', 'file', 'mimes:pdf,doc,docx', 'max:2048'],
            'resume_version_id' => ['required_without:resume', 'prohibits:resume', 'integer', 'min:1'],
            'screening_key' => 'nullable|string|size:64',
            'screening_answers' => 'nullable|array|max:10',
            'screening_answers.*' => 'nullable|string|max:2000',
            'cover_letter' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
