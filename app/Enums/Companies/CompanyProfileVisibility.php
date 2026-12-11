<?php

namespace App\Enums\Companies;

enum CompanyProfileVisibility: string
{
    case Public = 'public';
    case AuthenticatedUsers = 'authenticated_users';
    case Private = 'private';
}
