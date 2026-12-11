<?php

namespace App\Enums\Companies;

enum CompanyDocumentVisibility: string
{
    case Public = 'public';
    case Members = 'company_members';
    case Recruiters = 'authorized_recruiters';
    case Administrators = 'authorized_administrators';
    case Private = 'private';
}
