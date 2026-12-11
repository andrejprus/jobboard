<?php

namespace App\Enums\Companies;

enum CompanyContactMethod: string
{
    case Email = 'email';
    case Phone = 'phone';
    case PlatformMessage = 'platform_message';
    case ContactForm = 'contact_form';
    case ExternalWebsite = 'external_website';
}
