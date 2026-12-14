<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use App\Enums\Jobs\JobScheduleType;
use App\Enums\Jobs\JobWorkMode;

/** Source values take precedence. Keys beginning with _ are transient matcher inputs only. */
final class ExternalVacancyFacts
{
    private const LICENCE = 'AM|A[12]?|B1?|BE|C1?E?|D1?E?';

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    public static function extract(string $country, array $source): array
    {
        $country = strtoupper($country);
        $title = self::clean($source['title'] ?? match ($country) {
            'SE' => $source['headline'] ?? null,
            'LV' => $source['Vakances_nosaukums'] ?? null,
            'LT' => $source['profesijos_pareigybes_pav'] ?? null,
            default => null,
        });
        $fields = match ($country) {
            'SE' => [$source['description']['text'] ?? null, $source['description']['requirements'] ?? null,
                $source['description']['needs'] ?? null, $source['description']['conditions'] ?? null],
            'LT' => [$source['darbo_aprasymas_lt'] ?? null, $source['reik_kompetencijos_lt'] ?? null, $source['reik_gebejimai'] ?? null],
            default => [],
        };
        $text = implode("\n", array_unique(array_filter([$title, ...array_map(self::clean(...), [$source['summary'] ?? null, ...$fields])])));
        $structured = match ($country) {
            'SE' => self::sweden($source),
            'LV' => self::latvia($source),
            'LT' => self::lithuania($source),
            default => [],
        };
        $facts = self::known($structured) + self::fromText(mb_strtolower($title), mb_strtolower($text));
        if (isset($facts['experience_required'])) {
            $facts['no_experience'] = ! $facts['experience_required'];
        }
        if (($facts['driving_license_required'] ?? null) === false) {
            unset($facts['driving_licenses']);
        }

        return self::known($facts + ['_text' => $text]);
    }

    /** @param array<string,mixed> $ad
     * @return array<string,mixed> */
    private static function sweden(array $ad): array
    {
        $must = $ad['must_have'] ?? [];
        $licenses = array_filter(self::labels($ad['driving_license'] ?? []),
            static fn (string $code): bool => (bool) preg_match('/^(?:'.self::LICENCE.')$/D', $code));
        $education = self::labels($must['education_level'] ?? []);
        $type = $ad['employment_type']['label'] ?? null;
        $low = self::percent($ad['scope_of_work']['min'] ?? null);
        $high = self::percent($ad['scope_of_work']['max'] ?? null);
        if ($low !== null && $high !== null && $low > $high) {
            $low = $high = null;
        }

        return [
            'employment_type' => match ($ad['working_hours_type']['label'] ?? null) {
                'Heltid' => 'full-time',
                'Deltid' => 'part-time',
                default => $low === 100 ? 'full-time' : ($high !== null && $high < 100 ? 'part-time' : null),
            },
            'work_mode' => match ($ad['workplace_model']['label'] ?? null) {
                'Arbete på plats' => JobWorkMode::Office->value,
                'Hybridarbete' => JobWorkMode::Hybrid->value,
                'Distansarbete' => JobWorkMode::Remote->value,
                default => null,
            },
            'contract_type' => match ($type) {
                'Tillsvidareanställning (inkl. eventuell provanställning)', 'Tillsvidareanställning' => 'permanent',
                'Tidsbegränsad anställning', 'Visstidsanställning' => 'fixed_term',
                'Säsongsanställning', 'Vikariat', 'Sommarjobb / feriejobb' => 'temporary',
                default => ($ad['duration']['label'] ?? null) === 'Tills vidare' ? 'permanent' : null,
            },
            'schedule_type' => $type === 'Behovsanställning' ? JobScheduleType::OnCall->value : null,
            'salary_type' => match ($ad['salary_type']['label'] ?? null) {
                'Fast månads- vecko- eller timlön' => 'fixed',
                'Rörlig ackords- eller provisionslön' => 'variable',
                'Fast och rörlig lön' => 'mixed',
                default => null,
            },
            'experience_required' => self::flag($ad['experience_required'] ?? null) ?? (self::labels($must['work_experiences'] ?? []) ? true : null),
            'driving_license_required' => self::flag($ad['driving_license_required'] ?? null) ?? ($licenses ? true : null),
            'driving_licenses' => array_values($licenses),
            'access_to_own_car' => self::flag($ad['access_to_own_car'] ?? null),
            'openings' => self::positive($ad['number_of_vacancies'] ?? null),
            'scope_min_percent' => $low,
            'scope_max_percent' => $high,
            'education_level' => count($education) === 1 ? match ($education[0]) {
                'Gymnasial utbildning' => 'secondary',
                'Forskarutbildning' => 'doctorate',
                default => null,
            } : null,
            '_education' => [...$education, ...self::labels($must['education'] ?? [])],
            '_languages' => self::labels($must['languages'] ?? []),
            '_skills' => self::labels($must['skills'] ?? []),
            '_certifications' => self::labels($must['certifications'] ?? []),
        ];
    }

    /** @param array<string,mixed> $ad
     * @return array<string,mixed> */
    private static function latvia(array $ad): array
    {
        $hours = $ad['Darba_stundas_nedela'] ?? null;
        if (is_string($hours)) {
            $hours = str_replace(',', '.', trim($hours));
        }
        $schedule = $ad['Darba_laika_veids'] ?? null;

        return [
            'employment_type' => match ($ad['Slodzes_tips'] ?? null) {
                'Viena vesela slodze', 'Pilna slodze' => 'full-time',
                'Nepilna slodze' => 'part-time',
                default => $schedule === 'Nepilnais darba laiks' ? 'part-time' : null,
            },
            'schedule_type' => $schedule === 'Maiņu darbs' ? JobScheduleType::Shift->value : null,
            'weekly_hours' => is_numeric($hours) && $hours > 0 && $hours <= 168 ? $hours + 0 : null,
        ];
    }

    /** @param array<string,mixed> $ad
     * @return array<string,mixed> */
    private static function lithuania(array $ad): array
    {
        $experience = $ad['reik_darbo_patirtis'] ?? null;
        $education = self::clean($ad['reik_issilavinimo_pav'] ?? null);
        $skills = self::clean($ad['reik_gebejimai'] ?? null);
        $labels = preg_split('/\s*[,;]\s*/u', $skills, flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return [
            'contract_type' => match ($ad['kontrakto_tipas'] ?? null) {
                'Neterminuota' => 'permanent',
                'Terminuota' => 'fixed_term',
                'Sezoninė', 'Laikinoji' => 'temporary',
                'Pameistrystės' => 'apprenticeship',
                default => null,
            },
            'experience_required' => is_int($experience) && $experience >= 0 ? $experience > 0 : null,
            'education_level' => match ($education) {
                'Vidurinis bendro lavinimo' => 'secondary',
                'Profesinis', 'Vidurinis su profesine kvalif.', 'Pagrindinis su profesine kval.' => 'vocational',
                default => null,
            },
            'openings' => self::positive($ad['darbo_vietu_skaicius'] ?? null),
            'accommodation_provided' => self::flag($ad['ar_apgyvendina'] ?? null),
            'commute_paid' => self::flag($ad['ar_apmoka_keliones'] ?? null),
            'meals_provided' => self::flag($ad['ar_maitina'] ?? null),
            '_education' => $education !== '' ? [$education] : [],
            '_skills' => $labels,
            '_certifications' => array_values(preg_grep('/pažymėjim|sertifikat|licencij/iu', $labels) ?: []),
        ];
    }

    /**
     * Text also covers older imports which only have a title and summary.
     *
     * @return array<string,mixed>
     */
    private static function fromText(string $title, string $text): array
    {
        if ($text === '') {
            return [];
        }
        $full = self::signal($text, 'full[ -]?time|heltid\w*|pilna slodze|visas etatas|visu etatu|pilnu etatu');
        $part = self::signal($text, 'part[ -]?time|deltid\w*|nepilna slodze|nepiln\w* (?:darbo laik\w*|etatu)|puse etato|0[,.]5 etato');
        $experience = self::signal($text, '(?:prior |previous )?experience (?:is )?(?:required|mandatory)|(?:tidigare )?erfarenhet krävs|krav på erfarenhet|(?:būtina|reikalinga|privaloma) (?:darbo )?patirtis|(?:darbo )?patirtis (?:būtina|privaloma)|nepieciešama (?:darba )?pieredze');
        if (preg_match('/\b(?:no (?:prior |previous )?experience|without experience|experience (?:is )?not (?:required|necessary)|ingen (?:tidigare )?erfarenhet|erfarenhet (?:krävs inte|är (?:inte ett|inget) krav)|utan erfarenhet|be (?:darbo )?patirties|(?:darbo )?patirtis (?:nėra (?:būtina|reikalinga)|nebūtina|nereikalinga|neprivaloma)|nereikalaujame (?:darbo )?patirties|bez (?:darba )?pieredzes|pieredze nav (?:nepieciešama|obligāta))\b/u', $text)) {
            $experience = false;
        }
        $license = self::signal($text, 'driving licen[cs]e|driver[’\']s licen[cs]e|körkort|vairuotojo (?:pažymėjimas|teisės|teises)|vadītāja apliecība');
        preg_match_all('/\b('.self::LICENCE.')[ -](?:körkort|kategorij\w*)\b|\b(?:körkort|licen[cs]e (?:category|class)|vairuotojo pažymėjimas)[: ]+('.self::LICENCE.')\b/iu', $text, $classes);
        $codes = array_values(array_unique(array_map(strtoupper(...), array_filter([...$classes[1], ...$classes[2]]))));

        return [
            'employment_type' => match (true) {
                $part === true && ! $full => 'part-time',
                $full === true && ! $part => 'full-time',
                self::signal($title, 'freelance|frilans\w*|laisvai samdom\w*') === true => 'freelance',
                default => null,
            },
            'work_mode' => self::workMode($text),
            'schedule_type' => self::code($text, [
                JobScheduleType::Rotating->value => 'rotating shifts?|roterande schema|en vecka på och en vecka ledig|slenkan\w* grafik\w*',
                JobScheduleType::NightShift->value => 'night shifts?|nattarbete|nattskift|naktin\w* (?:pamain\w*|darb\w*)|nakts maiņ\w*',
                JobScheduleType::Shift->value => 'shift work|skiftarbete|skiftgång|pamainini\w* (?:darbas|grafik\w*)|darbas pamainomis|maiņu darbs',
                JobScheduleType::Flexible->value => 'flexible (?:schedule|hours)|flexibel arbetstid|flextid|lankst\w* (?:darbo )?grafik\w*|elastīgs darba laiks',
                JobScheduleType::Fixed->value => 'fixed (?:schedule|hours)|fast arbetstid|fiksuotas (?:darbo )?grafikas|fiksēts darba laiks',
                JobScheduleType::Weekend->value => 'weekends only|helgarbete|darbas savaitgaliais|darbs brīvdienās',
                JobScheduleType::OnCall->value => 'on[ -]call|behovsanställning|darbas pagal iškvietimą',
            ]),
            'contract_type' => self::code($text, [
                'permanent' => 'permanent (?:position|contract|employment)|tillsvidareanställning|neterminuota (?:darbo )?sutartis|uz nenoteiktu laiku',
                'fixed_term' => 'fixed[ -]term|visstidsanställning|tidsbegränsad anställning|terminuota (?:darbo )?sutartis|uz noteiktu laiku',
                'temporary' => 'temporary (?:position|contract|employment)|vikariat|säsongsarbete|sezoninis darbas|sezonas darbs',
                'apprenticeship' => 'apprenticeship|lärlingsanställning|pameistrystės (?:darbo )?sutartis',
            ]),
            'experience_level' => self::code($title, [
                'entry' => 'entry[ -]level',
                'junior' => 'junior|jaunesnysis|jaunāk\w*',
                'mid' => 'mid[ -]level',
                'senior' => 'senior|vyresnysis|vecākais',
                'lead' => 'team lead|tech lead|lead (?:developer|engineer)',
            ]),
            'education_level' => self::code($text, [
                'doctorate' => 'doctoral degree|doktorsexamen|daktaro laipsnis|doktora grāds',
                'master' => 'master[’\']?s? degree|masterexamen|magistro laipsnis|maģistra grāds',
                'bachelor' => 'bachelor[’\']?s? degree|kandidatexamen|bakalauro laipsnis|bakalaura grāds',
                'vocational' => 'vocational education|yrkesutbildning|profesinis išsilavinimas|profesionālā izglītība',
                'secondary' => 'secondary education|gymnasieutbildning|vidurinis išsilavinimas|vidējā izglītība',
            ]),
            'experience_required' => $experience,
            'internship' => self::signal($text, 'internship|praktikplats|praktikant(?:as|ė|s)?|darbo praktika|prakses vieta'),
            'relocation' => self::signal($text, 'relocation (?:assistance|support|package|provided|offered)|flyttbidrag|flytthjälp|pagalba persikeliant|pārcelšanās atbalsts'),
            'visa_sponsorship' => self::signal($text, 'visa sponsorship|visa support|visumsponsring|pagalba gaunant vizą|vīzas sponsorēšana'),
            'business_travel_required' => self::signal($text, 'business travel(?: is required)?|travel required|tjänsteresor|resor (?:ingår|krävs)|komandiruotės|komandiruočių|darba braucieni|komandējumi'),
            'driving_license_required' => $license ?? ($codes ? true : null),
            'driving_licenses' => $codes,
            'access_to_own_car' => self::signal($text, 'own car (?:is )?required|tillgång till egen bil|būtinas nuosavas automobilis|nepieciešams personīgais auto'),
        ];
    }

    private static function workMode(string $text): ?string
    {
        $distance = '(?:distansarbete|distansjobb|(?:arbeta|jobba|arbete) på distans)';
        $partial = '(?:delvis|visst|viss möjlighet till|möjlighet (?:till|att)(?: att)?(?: delvis| visst)?) '.$distance
            .'|'.$distance.'(?: upp till| i viss utsträckning| delvis)';
        $hybrid = self::signal($text, 'hybridarbete|hybridjobb|hybrid(?! (?:engine|car|vehicle|cloud|technology))|hibridini\w* darb\w*|hibrīd\w* darb\w*|(?:dalinai|iš dalies) nuotoliniu būdu|(?:partly|partially) remote|'.$partial);
        if ($hybrid === true) {
            return JobWorkMode::Hybrid->value;
        }
        if (self::signal($text, $partial) !== false && self::signal($text, 'remote(?:ly)?(?! (?:support|control|desktop|access|sensing|systems))|work from home|'.$distance.'|nuotolini\w* darb\w*|darb\w* nuotolini\w*|nuotoliniu būdu|darb\w* iš namų|attālināt\w* darb\w*|darbs attālināti') === true) {
            return JobWorkMode::Remote->value;
        }

        return self::signal($text, 'on[ -]?site|arbete på plats|darbas biure|darb\w* klātienē') === true ? JobWorkMode::Office->value : null;
    }

    /** @param array<string,string> $patterns */
    private static function code(string $text, array $patterns): ?string
    {
        foreach ($patterns as $code => $pattern) {
            if (self::signal($text, $pattern) === true) {
                return $code;
            }
        }

        return null;
    }

    /** Distinguish an explicitly excluded condition from an unknown one. */
    private static function signal(string $text, string $pattern): ?bool
    {
        $subject = '\b(?:'.$pattern.')\b';
        if (! preg_match('~'.$subject.'~u', $text)) {
            return null;
        }
        $before = '\b(?:no|not|without|inte|ingen|inget|inga|ej|utan|be|ne|nėra|nesiūlome|nesuteikiame|nav|bez|nepiedāvājam)\s+(?:\w+[ -]){0,2}';
        $after = '\s+(?:(?:is|are|är|krävs|erbjuds|ingår|tillåts|finns|gäller|ges)\s+)?(?:not|unavailable|optional|preferred|inte|ej|inget krav|meriterande|ett plus|nėra|nebus|nebūtinas|nereikalingas|nenumatytos|negalimas|neįmanomas|nesiūlomas|nav|netiek)\b';

        return ! preg_match('~'.$before.$subject.'|'.$subject.$after.'~u', $text);
    }

    private static function flag(mixed $value): ?bool
    {
        return match ($value) {
            '1', 1, true => true,
            '0', 0, false => false,
            default => null,
        };
    }

    private static function positive(mixed $value): ?int
    {
        return is_int($value) && $value > 0 ? $value : null;
    }

    private static function percent(mixed $value): ?int
    {
        return is_int($value) && $value > 0 && $value <= 100 ? $value : null;
    }

    /** @return list<string> */
    private static function labels(mixed $items): array
    {
        $labels = [];
        foreach (is_array($items) ? $items : [] as $item) {
            $value = self::clean($item['label'] ?? null);
            if ($value !== '') {
                $labels[] = $value;
            }
        }

        return array_values(array_unique($labels));
    }

    private static function clean(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $text = strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return trim((string) preg_replace('~(?:https?://|www\.)\S+|\S+@\S+|\+?(?:\d[ ().-]*){7,}|\b(?:kontaktperson|kontaktinis asmuo|kontaktpersona|contact person)\b[^\r\n]*~iu', ' ', $text));
    }

    /** @param array<string,mixed> $values
     * @return array<string,mixed> */
    private static function known(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);
    }
}
