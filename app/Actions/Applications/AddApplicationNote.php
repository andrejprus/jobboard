<?php

namespace App\Actions\Applications;

use App\Services\CompanyTeams\CompanyAccess;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Validation\ValidationException;

final class AddApplicationNote
{
    public const BODY_LIMIT = 6000;

    public function handle(RecruitmentScope $scope, int $application, array $data): int
    {
        $fields = RichTextDocument::withPlainFields($data, ['body' => self::BODY_LIMIT]);
        if (blank($fields['body'] ?? null)) {
            throw ValidationException::withMessages([
                'body' => __('validation.required', ['attribute' => __('validation.attributes')['body'] ?? 'body']),
            ]);
        }

        $record = $scope->applications(CompanyAccess::APPLICATIONS_MANAGE)->findOrFail($application, ['id']);

        return $record->recruitmentNotes()->create([
            'author_id' => $scope->actor->id,
            'body' => $fields['body'],
            'body_document' => $fields['body_document'],
        ])->getKey();
    }
}
