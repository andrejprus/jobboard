<?php

namespace App\Enums\Jobs;

enum PartnerFeed: string
{
    case Nva = 'LV';
    case JobStream = 'SE';

    public function dataset(): string
    {
        return match ($this) {
            self::Nva => 'https://data.gov.lv/dati/dataset/vakances',
            self::JobStream => 'https://data.arbetsformedlingen.se/dataservice/jobstream/',
        };
    }

    public function today(): string
    {
        return now($this === self::Nva ? 'Europe/Riga' : 'Europe/Stockholm')->toDateString();
    }

    public function url(string $id): string
    {
        return match ($this) {
            self::Nva => 'https://cvvp.nva.gov.lv/#/pub/vakances/'.$id,
            self::JobStream => 'https://arbetsformedlingen.se/platsbanken/annonser/'.$id,
        };
    }
}
