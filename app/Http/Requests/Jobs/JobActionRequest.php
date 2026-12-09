<?php

namespace App\Http\Requests\Jobs;

use App\Enums\Jobs\JobCommand;
use App\Rules\Fields;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class JobActionRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'company_id' => Fields::id()->nullable(),
            'action' => FluentRule::field()->required()->in(array_column(JobCommand::cases(), 'value')),
            'expires_at' => FluentRule::date()->nullable()->requiredIf('action', JobCommand::Extend->value)->after('now'),
            'include' => FluentRule::field()->missing(),
        ];
    }

    public function command(): JobCommand
    {
        return JobCommand::from($this->validated('action'));
    }

    public function extensionDeadline(): CarbonInterface
    {
        return Carbon::parse($this->validated('expires_at'));
    }
}
