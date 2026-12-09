<?php

namespace App\Http\Requests;

use App\Support\Candidates\ResumeUpload;
use Illuminate\Foundation\Http\FormRequest;

class SubmitApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        $resume = ['bail', 'nullable', 'prohibits:resume_version_id', 'file'];
        $resume = $this->routeIs('audience.candidate.apply')
            ? [...$resume, 'max:10240', new ResumeUpload]
            : [...$resume, 'mimes:pdf,doc,docx', 'max:2048'];

        return [
            'resume' => $resume,
            'resume_version_id' => ['nullable', 'prohibits:resume', 'integer', 'min:1'],
            'screening_key' => 'nullable|string|size:64',
            'screening_answers' => 'nullable|array|max:10',
            'cover_letter' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
