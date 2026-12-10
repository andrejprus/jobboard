<?php

namespace App\Http\Requests\Notifications;

use App\Http\Requests\Support\FeedCursor;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ResumeAlertFeedRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'include' => FluentRule::field()->missing(),
            'limit' => Fields::perPage()->nullable(),
            'cursor' => FeedCursor::rule(['created_at' => FeedCursor::timestamp(...), 'id' => FeedCursor::positiveId(...)]),
        ];
    }
}
