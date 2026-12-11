<?php

namespace App\Http\Requests\Support;

use App\Rules\Fields;

final class PublicPageRequest extends PageRequest
{
    private bool $invalidPage = false;

    protected function prepareForValidation(): void
    {
        if (! $this->query->has('page')) {
            return;
        }

        $page = filter_var($this->query->all()['page'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 1_000_000],
        ]);
        $this->invalidPage = $page === false;
        $this->query->set('page', $page === false ? 1 : $page);
    }

    public function rules(): array
    {
        return ['page' => Fields::page()->sometimes()];
    }

    public function isFirstPage(): bool
    {
        return ! $this->invalidPage && $this->pageNumber() === 1;
    }

    public function isValidPage(int $lastPage): bool
    {
        return ! $this->invalidPage && $this->pageNumber() <= max(1, $lastPage);
    }

    public function isSearchVariant(): bool
    {
        foreach ($this->query->keys() as $key) {
            if (! in_array($key, ['lang', 'page', 'source', 'gclid', 'fbclid'], true) && ! str_starts_with($key, 'utm_')) {
                return true;
            }
        }

        return false;
    }
}
