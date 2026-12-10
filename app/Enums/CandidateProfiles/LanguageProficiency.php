<?php

namespace App\Enums\CandidateProfiles;

use App\Enums\HasValues;

enum LanguageProficiency: string
{
    use HasValues;

    case A1 = 'A1';
    case A2 = 'A2';
    case B1 = 'B1';
    case B2 = 'B2';
    case C1 = 'C1';
    case C2 = 'C2';
    case Native = 'native';

    /** @return list<self> */
    public function atLeast(): array
    {
        return array_slice(self::cases(), (int) array_search($this, self::cases(), true));
    }
}
