<?php

namespace App\Http\Requests\Admin;

use App\Support\Geography\LocationFilters;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class AdminFilters extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'search' => FluentRule::string()
                ->sometimes()
                ->nullable()
                ->max(255),
            'page' => FluentRule::integer()
                ->sometimes()
                ->min(1),
            'per_page' => FluentRule::integer()
                ->sometimes()
                ->min(1)
                ->max(50),
            'sort' => FluentRule::string()
                ->sometimes()
                ->in(['id', 'name', 'title', 'email', 'created_at', 'status']),
            'direction' => FluentRule::string()
                ->sometimes()
                ->in(['asc', 'desc']),
            'period' => FluentRule::string()
                ->sometimes()
                ->in(['today', 'week', 'month', 'year', 'all']),
            ...LocationFilters::rules(),
            'country' => FluentRule::string()
                ->sometimes()
                ->nullable()
                ->max(100),
            'city' => FluentRule::string()
                ->sometimes()
                ->nullable()
                ->max(100),
            'locale' => FluentRule::string()
                ->sometimes()
                ->nullable()
                ->max(12),
            'category' => FluentRule::integer()
                ->sometimes()
                ->nullable()
                ->min(1),
            'company' => FluentRule::integer()
                ->sometimes()
                ->nullable()
                ->min(1),
            'status' => FluentRule::string()
                ->sometimes()
                ->nullable()
                ->max(32),
            'moderation_status' => FluentRule::string()
                ->sometimes()
                ->nullable()
                ->in(['approved', 'hidden', 'rejected', 'corrections_requested']),
            'role' => FluentRule::string()
                ->sometimes()
                ->nullable()
                ->in(['candidate', 'employer', 'admin']),
        ];
    }

    public function pageSize(): int
    {
        return (int) $this->validated('per_page', 20);
    }
}
