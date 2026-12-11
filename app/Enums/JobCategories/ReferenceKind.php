<?php

namespace App\Enums\JobCategories;

enum ReferenceKind: string
{
    case Categories = 'categories';
    case Skills = 'skills';
    case EmploymentTypes = 'employment_types';
    case Subcategories = 'subcategories';
    case Professions = 'professions';
    case Positions = 'positions';
    case ExperienceLevels = 'experience_levels';
}
