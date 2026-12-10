<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\Support\FeedCursor;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ChatInboxRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'include' => FluentRule::field()->missing(),
            'search' => Fields::text(150)->nullable(),
            'company_id' => Fields::id()->nullable(),
            'limit' => Fields::perPage()->nullable(),
            'cursor' => FeedCursor::rule(['updated_at' => FeedCursor::timestamp(...), 'id' => FeedCursor::positiveId(...)]),
            'summary' => FluentRule::boolean()->nullable()->prohibits('cursor', 'search', 'limit'),
        ];
    }
}
