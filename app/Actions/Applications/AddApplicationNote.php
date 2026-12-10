<?php

namespace App\Actions\Applications;

use App\Services\ContentManagement\RichTextDocument;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;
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

        return DB::table('recruitment_notes')->insertGetId([
            'application_id' => $application,
            'author_id' => $scope->actor->id,
            'body' => $fields['body'],
            'body_document' => $fields['body_document'] === null ? null : json_encode($fields['body_document'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
