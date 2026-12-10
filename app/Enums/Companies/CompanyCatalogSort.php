<?php

namespace App\Enums\Companies;

enum CompanyCatalogSort: string
{
    case Id = 'id';
    case Name = 'name';
    case CreatedAt = 'created_at';

    public function column(): string
    {
        return 'companies.'.$this->value;
    }
}
