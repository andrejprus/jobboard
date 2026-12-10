<?php

namespace App\Enums\Users;

enum UserCatalogSort: string
{
    case Id = 'id';
    case Name = 'name';
    case Email = 'email';
    case CreatedAt = 'created_at';
    case Status = 'status';

    public function column(): string
    {
        return $this === self::Status ? 'users.blocked_at' : 'users.'.$this->value;
    }
}
