<?php

namespace App\Http\Requests\Candidate;

use App\Models\Candidate\Resume;
use App\Support\Candidates\ResumeUpload;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResumeDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('resumes.own');
    }

    public function rules(): array
    {
        $creating = $this->routeIs('audience.candidate.resumes.store');

        return [
            'title' => ($creating ? 'required' : 'prohibited').'|string|max:150',
            'language' => [$creating ? 'required' : 'prohibited', 'string', 'max:16', 'regex:/^[a-zA-Z]{2,3}([_-][a-zA-Z]{2,4})?$/'],
            'visibility' => [$creating ? 'sometimes' : 'prohibited', Rule::in(Resume::ACCEPTED_VISIBILITIES)],
            'is_default' => [$creating ? 'sometimes' : 'prohibited', 'boolean'],
            'file' => ['bail', 'required_without:content', 'prohibits:content', 'file', 'max:10240', new ResumeUpload],
            'content' => 'required_without:file|array:name,headline,summary,experience,education,skills,contacts',
            'content.name' => 'required_with:content|string|max:150',
            'content.headline' => 'nullable|string|max:150',
            'content.summary' => 'nullable|string|max:4000',
            'content.experience' => 'nullable|string|max:10000',
            'content.education' => 'nullable|string|max:6000',
            'content.skills' => 'nullable|string|max:4000',
            'content.contacts' => 'nullable|string|max:2000',
            'template' => 'required_with:content|in:classic,modern,compact',
        ];
    }
}
