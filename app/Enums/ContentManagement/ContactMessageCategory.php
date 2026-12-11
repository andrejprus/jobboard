<?php

namespace App\Enums\ContentManagement;

enum ContactMessageCategory: string
{
    case General = 'general';
    case Account = 'account';
    case Vacancy = 'vacancy';
    case Content = 'content';
    case Privacy = 'privacy';
    case Accessibility = 'accessibility';
}
