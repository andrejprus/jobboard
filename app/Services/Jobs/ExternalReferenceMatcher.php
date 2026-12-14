<?php

namespace App\Services\Jobs;

use App\Enums\JobCategories\OccupationLinkKind;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\OccupationSynonym;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSynonym;
use Illuminate\Container\Attributes\Scoped;

/** One instance per import. The source must state a requirement, independently of the occupation. */
#[Scoped]
final class ExternalReferenceMatcher
{
    private const FIELDS = [
        '_languages' => 'languages', '_skills' => 'skills', '_certifications' => 'certifications', '_education' => 'education_level',
    ];

    private const BENEFITS = [
        'accommodation_provided' => 'accommodation-support',
        'commute_paid' => 'commuter_support',
        'meals_provided' => 'meals-provided',
    ];

    /** Extra source wording, keyed by catalogue codes. Never creates a missing catalogue entry. */
    private const TERMS = [
        'languages' => [
            'sv' => ['svenska', 'svensk', 'švedų', 'zviedru'],
            'en' => ['engelska', 'engelsk'], 'lt' => ['litauiska'], 'lv' => ['lettiska'],
            'ru' => ['ryska'], 'de' => ['tyska'], 'pl' => ['polska'], 'uk' => ['ukrainska'],
            'fi' => ['finska'], 'no' => ['norska'], 'da' => ['danska'], 'et' => ['estniska'],
            'fr' => ['franska'], 'es' => ['spanska'], 'it' => ['italienska'], 'pt' => ['portugisiska'],
        ],
        'education_level' => [
            'secondary' => ['gymnasial utbildning', 'gymnasieutbildning', 'gymnasieexamen', 'vidurinio išsilavinimo', 'vidējā vispārējā izglītība'],
            'vocational' => ['yrkesutbildning', 'profesinio išsilavinimo', 'profesionālā vidējā izglītība'],
            'bachelor' => ['kandidatexamen', 'bakalauro', 'bakalaura', 'bakalauras', 'bakalaurs'],
            'master' => ['masterexamen', 'magisterexamen', 'magistro', 'maģistra', 'magistras', 'maģistrs'],
            'doctorate' => ['doktorsexamen', 'daktaro laipsnis', 'doktora grāds', 'PhD'],
        ],
        'benefits' => [
            'health_insurance' => ['sjukvårdsförsäkring', 'hälsoförsäkring', 'sveikatos draudimą', 'veselības apdrošināšanu'],
            'professional-training' => ['betald utbildning', 'vi står för utbildning', 'vi står för allt utbildning', 'apmokymai darbo vietoje', 'apmaksātas apmācības'],
            'company-car' => ['tjänstebil', 'förmånsbil', 'du kör vår bil', 'tarnybinis automobilis', 'darbo automobilis', 'dienesta auto', 'dienesta automašīna'],
            'flexible-schedule' => ['flexibla arbetstider', 'flextid', 'lankstus darbo grafikas', 'elastīgs darba laiks'],
            'pension-contributions' => ['tjänstepension'], 'sports-compensation' => ['friskvårdsbidrag'],
            'free-parking' => ['fri parkering', 'nemokamas parkavimas', 'bezmaksas autostāvvieta'],
            'free-lunch' => ['fri lunch', 'nemokami pietūs', 'bezmaksas pusdienas'],
            'accommodation-support' => ['boende ingår', 'suteikiame apgyvendinimą', 'nodrošinām dzīvesvietu'],
        ],
        'certifications' => [
            'code-95' => ['kod 95', '95 kodas', '95 kodo', '95 kods', 'YKB', 'yrkeskompetensbevis'],
            'adr' => ['ADR intyg', 'ADR pažymėjimas', 'ADR apliecība'],
            'forklift-licence' => ['truckkort', 'autokrautuvo pažymėjimas', 'autokrāvēja vadītāja apliecība'],
        ],
    ];

    /** JobTech wording and Baltic inflections not present in the ESCO translations. */
    private const SKILL_TERMS = [
        'drive vehicles' => ['du kör vår bil', 'vairuoti automobilį', 'vadīt automašīnu'],
        'manoeuvre heavy trucks' => ['köra lastbil', 'vairuoti sunkvežimį', 'vadīt kravas automašīnu'],
        'have computer literacy' => ['datorvana', 'datorzināšanas', 'datorprasmes', 'darbo kompiuteriu įgūdžiai', 'kompiuterinis raštingumas'],
        'operate cash register' => ['kassavana', 'darbas kasos aparatu', 'darbo kasos aparatu įgūdžiai', 'darbs ar kases aparātu'],
        'handle paperwork' => ['dokumentų tvarkymo įgūdžiai', 'dokumentu kārtošana'],
        'work independently' => ['arbeta självständigt', 'dirbti savarankiškai', 'strādāt patstāvīgi'],
        'operate forklift' => ['truckkörning', 'köra truck', 'darbas autokrautuvu', 'darbs ar autokrāvēju'],
        'sales activities' => ['försäljning', 'pardavimų patirtis', 'pārdošanas pieredze'],
        'customer service' => ['kundservice', 'kundtjänst', 'klientų aptarnavimo', 'klientu apkalpošanas'],
        'communicate with customers' => ['möter kunder', 'bendrauti su klientais', 'komunikācija ar klientiem'],
        'work in teams' => ['arbeta i team', 'darbas komandoje', 'dirbti komandoje', 'darbs komandā', 'strādāt komandā'],
        'use microsoft office' => ['MS Office', 'Microsoft Office'],
        'welding techniques' => ['svetsning', 'suvirinimo darbai', 'metināšanas darbi'],
    ];

    /** @var array<string, array<string, int|string|false>> False denotes an ambiguous label. */
    private array $index = [];

    /** @var array<string, array<int, true>> Phrase lengths present for each initial word. */
    private array $lengths = [];

    /** @var array<string, array<string, int|string>> */
    private array $codes = [];

    /** @var array<string, true> */
    private array $specificSkills = [];

    private bool $loaded = false;

    /** @return array{skills?:list<int>, certifications?:list<int>, languages?:list<string>, benefits?:list<string>, specialization_id?:int, education_level?:string} */
    public function match(string $country, array $facts, string $text, ?int $professionId): array
    {
        if (! $this->loaded) {
            $this->load();
        }

        $found = [];
        $education = $facts['education_level'] ?? null;
        if (is_string($education) && isset($this->codes['education_level'][$education])) {
            $found['education_level'][$education] = $education;
        }
        foreach (self::FIELDS as $source => $field) {
            foreach ((array) ($facts[$source] ?? []) as $label) {
                if (! is_string($label)) {
                    continue;
                }
                $key = self::key($label);
                $value = $this->codes[$field][mb_strtolower(trim($label))] ?? $this->index[$field][$key] ?? null;
                if ($field === 'languages' && $value === null) {
                    $key = preg_replace('/(?: (?:kalb\w*|valod\w*|sprak|language|[abc][12]))+$/u', '', $key);
                    $value = $this->index[$field][$key] ?? $this->codes[$field][$key] ?? null;
                }
                if ($value) {
                    $found[$field][$value] = $value;
                }
            }
        }
        $licences = ($facts['driving_license_required'] ?? null) === false ? [] : ($facts['driving_licenses'] ?? []);
        foreach ((array) $licences as $class) {
            $id = is_string($class) ? $this->codes['certifications']['driving-licence-'.strtolower(trim($class))] ?? null : null;
            if ($id) {
                $found['certifications'][$id] = $id;
            }
        }

        $position = 'position:'.$professionId;
        $fields = ['languages', 'benefits', 'certifications', 'skills'];
        if (! isset($found['education_level'])) {
            $fields[] = 'education_level';
        }
        if (isset($this->index[$position])) {
            $fields[] = $position;
        }

        foreach (preg_split('/[\r\n;!?]+|\.(?=\s|$)|,\s*(?=men |bet |tačiau |but )/iu', $text, flags: PREG_SPLIT_NO_EMPTY) as $clause) {
            $words = explode(' ', self::key($clause));
            $consumed = [];
            foreach ($words as $i => $word) {
                foreach ($this->lengths[$word] ?? [] as $length => $_) {
                    if ($i + $length > count($words)) {
                        continue;
                    }
                    $term = $length === 1 ? $word : implode(' ', array_slice($words, $i, $length));
                    foreach ($fields as $field) {
                        $value = $this->index[$field][$term] ?? null;
                        if (! $value || $i < ($consumed[$field] ?? 0)) {
                            continue;
                        }
                        $consumed[$field] = $i + $length;
                        if (isset($found[$field][$value])) {
                            continue;
                        }
                        $left = implode(' ', array_slice($words, max(0, $i - 5), min(5, $i)));
                        $right = implode(' ', array_slice($words, $i + $length, 5));
                        if ($this->affirmed($country, $field, $term, $left, $right)) {
                            $found[$field][$value] = $value;
                        }
                    }
                }
            }
        }

        if (($facts['driving_license_required'] ?? null) === false && isset($found['certifications'])) {
            foreach ($this->codes['certifications'] ?? [] as $code => $id) {
                if (str_starts_with((string) $code, 'driving-licence-')) {
                    unset($found['certifications'][$id]);
                }
            }
        }
        foreach (self::BENEFITS as $flag => $benefit) {
            if (($facts[$flag] ?? null) === true && isset($this->codes['benefits'][$benefit])) {
                $found['benefits'][$benefit] = $benefit;
            } elseif (($facts[$flag] ?? null) === false) {
                unset($found['benefits'][$benefit]);
            }
        }

        $result = [];
        foreach (array_filter($found) as $field => $values) {
            if ($field === $position || $field === 'education_level') {
                if (count($values) === 1) {
                    $result[$field === $position ? 'specialization_id' : $field] = reset($values);
                }
            } else {
                $result[$field] = array_values($values);
            }
        }

        return $result;
    }

    private function affirmed(string $country, string $field, string $term, string $left, string $right): bool
    {
        if (preg_match('/(?:^| )(?:inte|ingen|inget|inga|utan|ej|ne|nereikia|nereikalaujame|nereikalaujama|bez|nav|nepiepras[a-z]*|nenodrosinam|no|not|without|не|без)(?: \S+){0,3}$/u', $left)
            || preg_match('/^(?:(?:ar|ett|plus|is|are|zin[a-z]*|prasmes|kalb[a-z]*|mokej[a-z]*|valod[a-z]*|patirtis|pieredze|erfarenhet|behovs|kravs|kenntnisse|язык) )*(?:ej|inte|inget krav|nera|neprival[a-z]*|nebutin[a-z]*|nereik[a-z]*|nereikal[a-z]*|nesuteik[a-z]*|nav|netiek|not|не)(?: |$)/u', $right)) {
            return false;
        }
        if ($field !== 'benefits' && preg_match('/^(?:ar (?:ett )?plus|ar meriterande|but not required|privalumas|velama)(?: |$)/u', $right)) {
            return false;
        }
        if ($field === 'languages') {
            if (strlen($term) < 3) {
                return false;
            }

            return preg_match('/\b(?:language[s]?|speak\w*|fluent\w*|knowledge|[abc][12]|язык\w*|владение|kalb\w*|mokej\w*|moketi|valod\w*|zinas\w*|prasmes|parval\w*|prata\w*|tala\w*|sprak\w*|beharska\w*|flytande|obehindrat|kunskaper|skrift|kravs|tal)\b/u', $left.' '.$term.' '.$right) === 1;
        }
        if ($field !== 'skills') {
            return true;
        }

        if (isset($this->index['languages'][$term]) || (mb_strlen($term) < 3 && $term !== 'c#')) {
            return false;
        }
        if (isset($this->specificSkills[$term])) {
            return true;
        }

        $cue = match ($country) {
            'SE' => 'erfarenhet|kunskap\w*|kompetens\w*|beharska\w*|krav|kravs|vana',
            'LV' => 'pieredz\w*|prasm\w*|zinas\w*|iema\w*|parval\w*|nepieciesam\w*|prasibas',
            'LT' => 'patirt\w*|mokej\w*|moketi|geb\w*|igudzi\w*|isman\w*|reikalavimai|darbas',
            default => '',
        };

        return preg_match('/\b(?:skills?|experience|proficien\w*|knowledge|required|опыт|знани\w*|'.($cue ?: 'ability').')\b/u', $left.' '.$right) === 1;
    }

    public static function sourceLanguage(string $term): ?string
    {
        $name = mb_strtolower(trim($term));
        foreach (self::TERMS['languages'] as $code => $aliases) {
            if (in_array($name, $aliases, true)) {
                return $code;
            }
        }

        return null;
    }

    private static function key(string $text): string
    {
        $text = strtr(mb_strtolower($text), [
            'ā' => 'a', 'ą' => 'a', 'ä' => 'a', 'å' => 'a', 'č' => 'c', 'ē' => 'e', 'ę' => 'e', 'ė' => 'e',
            'ģ' => 'g', 'ī' => 'i', 'į' => 'i', 'ķ' => 'k', 'ļ' => 'l', 'ņ' => 'n', 'ö' => 'o', 'š' => 's',
            'ū' => 'u', 'ų' => 'u', 'ž' => 'z',
        ]);

        return trim(preg_replace('/[^\p{L}\p{N}+#]+/u', ' ', $text));
    }

    private function add(string $field, int|string $value, string $label): void
    {
        $key = self::key($label);
        if ($key === '') {
            return;
        }

        $existing = $this->index[$field][$key] ?? $value;
        $this->index[$field][$key] = $existing === $value ? $value : false;
        $this->lengths[explode(' ', $key, 2)[0]][substr_count($key, ' ') + 1] = true;
    }

    private function load(): void
    {
        $skills = Skill::query()->visibleForDiscovery()->pluck('name', 'id')->all();
        $names = [];
        foreach ($skills as $id => $name) {
            $this->add('skills', $id, $name);
            $key = self::key($name);
            $names[$key] = isset($names[$key]) ? false : $id;
        }
        foreach (SkillSynonym::query()->select(['skill_id', 'name'])->cursor() as $synonym) {
            if (isset($skills[$synonym->skill_id])) {
                $this->add('skills', $synonym->skill_id, $synonym->name);
            }
        }

        $broader = [];
        $links = OccupationReferenceLink::query()->enabled()->where('kind', OccupationLinkKind::Broader)
            ->select(['occupation_id', 'reference_id']);
        foreach ($links->cursor() as $link) {
            $broader[$link->occupation_id][] = $link->reference_id;
        }

        $active = ReferenceEntry::query()->where('active', true)->withoutInactiveAncestors();
        $professions = (clone $active)->where('kind', 'professions')->pluck('id', 'id')->all();
        $entries = $active->whereIn('kind', ['skills', 'certifications', 'languages', 'benefits', 'education_levels', 'positions', 'professions'])
            ->select(['id', 'parent_id', 'native_id', 'kind', 'name', 'code', 'labels']);
        $references = [];
        foreach ($entries->cursor() as $entry) {
            $targets = match ($entry->kind) {
                'skills' => isset($skills[$entry->native_id]) ? ['skills' => $entry->native_id] : [],
                'certifications' => ['certifications' => $entry->id],
                'positions' => isset($professions[$entry->parent_id]) ? ['position:'.$entry->parent_id => $entry->id] : [],
                'professions' => array_fill_keys(array_map(static fn ($parent) => 'position:'.$parent,
                    array_filter($broader[$entry->id] ?? [], static fn ($parent) => isset($professions[$parent]))), $entry->id),
                'education_levels' => ['education_level' => $entry->code],
                default => [$entry->kind => $entry->code],
            };
            if (! $targets) {
                continue;
            }

            $references[$entry->id] = $targets;
            $labels = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            foreach ($targets as $field => $value) {
                foreach ([$entry->name, ...array_values($labels), ...(self::TERMS[$field][$entry->code] ?? [])] as $label) {
                    if (is_string($label)) {
                        $this->add($field, $value, $label);
                    }
                }
                $this->codes[$field][mb_strtolower($entry->code)] = $value;
                if ($field === 'certifications') {
                    $this->add($field, $value, $entry->code);
                }
            }
        }

        $aliases = OccupationSynonym::query()->visible()->select(['reference_id', 'name']);
        foreach ($aliases->cursor() as $alias) {
            foreach ($references[$alias->reference_id] ?? [] as $field => $value) {
                $this->add($field, $value, $alias->name);
            }
        }
        $sources = ReferenceSourceRecord::query()->whereNotNull('search_terms')->select(['reference_id', 'search_terms']);
        foreach ($sources->cursor() as $source) {
            foreach ($references[$source->reference_id] ?? [] as $field => $value) {
                foreach (explode("\x1f", $source->search_terms) as $term) {
                    $this->add($field, $value, $term);
                }
            }
        }

        // An ESCO synonym may itself be the exact native title of a different skill.
        foreach ($names as $key => $id) {
            $this->index['skills'][$key] = $id;
        }
        foreach (self::SKILL_TERMS as $name => $aliases) {
            $id = $this->index['skills'][$name] ?? null;
            if ($id) {
                foreach ($aliases as $alias) {
                    $this->add('skills', $id, $alias);
                    $this->specificSkills[self::key($alias)] = true;
                }
            }
        }
        foreach (['PHP', 'JavaScript', 'TypeScript', 'Python', 'Laravel', 'Symfony', 'C++', 'C#', 'SQL', 'Docker', 'Kubernetes', 'React', 'Vue.js', 'Git', 'Excel'] as $name) {
            $this->specificSkills[self::key($name)] = true;
        }
        // Match a full phrase before any shorter, nested label from the same field.
        foreach ($this->lengths as &$lengths) {
            krsort($lengths);
        }
        $this->loaded = true;
    }
}
