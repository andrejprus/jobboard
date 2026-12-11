<?php

namespace Database\Seeders;

use App\Models\Companies\Company;
use App\Models\Geography\City;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\ReferenceCatalog;
use Database\Seeders\Support\FactoryCompanyCopy;
use Database\Seeders\Support\LegacyCompanyFixtures;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class DevelopmentCompanyProfilesSeeder extends Seeder
{
    // Public meeting places for the fictional offices. A marker identifies the square itself.
    private const OFFICES = [
        ['Vilnius', 'LT-VL', 'Katedros aikštė', '01143', 54.6858, 25.2878],
        ['Kaunas', 'LT-KU', 'Vienybės aikštė', '44240', 54.8995, 23.9136],
        ['Klaipėda', 'LT-KL', 'Teatro aikštė', '91247', 55.7086, 21.1318],
        ['Šiauliai', 'LT-SA', 'Prisikėlimo aikštė', '76295', 55.9313, 23.3159],
        ['Panevėžys', 'LT-PN', 'Laisvės aikštė', '35200', 55.7287, 24.3634],
    ];

    // Industry, what the team does, products and services, purpose.
    private const SECTORS = [
        'software' => ['technology', 'Kuriame internetines programas ir padedame jas prižiūrėti.', 'Klientų savitarnos portalai, užsakymų valdymo sistemos ir jų integracijos. Komanda prižiūri visą kelią nuo vartotojų tyrimų iki išleistos programos stebėsenos.', 'Siekiame, kad kasdienes užduotis žmonės galėtų patikimai atlikti internetu.'],
        'design' => ['technology', 'Projektuojame skaitmenines paslaugas kartu su jų naudotojais.', 'Naudotojų tyrimai, interaktyvūs prototipai, dizaino sistemos ir prieinamumo vertinimas.', 'Norime, kad viešosios ir verslo paslaugos būtų suprantamos jau pirmą kartą jomis naudojantis.'],
        'finance' => ['finance', 'Padedame mažoms įmonėms planuoti pajamas ir išlaidas.', 'Pinigų srautų prognozės, valdymo ataskaitos ir komandų mokymai apie biudžeto planavimą.', 'Siekiame, kad įmonių vadovai galėtų pagrįsti finansinius sprendimus aiškiais duomenimis.'],
        'logistics' => ['logistics', 'Planuojame krovinių judėjimą nuo sandėlio iki gavėjo.', 'Vietiniai pristatymo maršrutai, atsargų apskaita ir siuntų sekimas verslo klientams.', 'Siekiame mažinti tuščių reisų skaičių ir laiku informuoti gavėjus apie pristatymą.'],
        'retail' => ['retail', 'Padedame prekybininkams derinti parduotuvių ir elektroninės prekybos veiklą.', 'Prekių asortimento planavimas, elektroninių katalogų priežiūra ir užsakymų atsiėmimo procesai.', 'Siekiame, kad pirkėjai lengvai rastų reikalingą prekę ir patogų pristatymo būdą.'],
        'hospitality' => ['hospitality', 'Organizuojame svečių priėmimą ir nedidelius renginius.', 'Renginių koordinavimas, svečių registracija ir individualios programos konferencijų dalyviams.', 'Norime, kad kiekvienas svečias jaustųsi laukiamas ir iš anksto žinotų, ko tikėtis.'],
        'manufacturing' => ['manufacturing', 'Projektuojame ir surenkame nedideles įrangos serijas.', 'Bandomieji prototipai, surinkimo įrankiai, kokybės patikros ir įrangos priežiūra.', 'Siekiame, kad įrangą būtų patogu taisyti ir naudoti daugelį metų.'],
        'energy' => ['construction', 'Padedame pastatų valdytojams taupyti šilumą ir elektrą.', 'Energijos vartojimo matavimai, pastatų atnaujinimo planai ir įgyvendintų sprendimų stebėsena.', 'Siekiame mažinti energijos nuostolius, išsaugodami patogias sąlygas pastatų naudotojams.'],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        LegacyCompanyFixtures::recognize();
        $industries = ReferenceEntry::query()->where('kind', 'industries')->where('active', true)->get()->keyBy('code');
        $languages = ReferenceEntry::query()->where('kind', 'languages')->where('active', true)
            ->whereIn('code', ['lt', 'en'])->pluck('code')->all();
        $cities = City::query()->where('type', 'city')->where('is_active', true)->whereRelation('country', 'code', 'LT')
            ->whereIn('name', array_column(self::OFFICES, 0))->whereHas('region', fn ($query) => $query->whereIn('code', array_column(self::OFFICES, 1)))
            ->with('region')->get()->keyBy(fn (City $city) => $city->region->code.'|'.$city->name);

        $companies = Company::query()->whereHas('user', fn ($query) => $query->employers()->accountAvailable()->where('is_demo', true)
            ->where('email', 'not like', '%@companies.demo.jobboard.test'))
            ->select('id')->lazyById(50);
        foreach ($companies as $row) {
            DB::transaction(function () use ($row, $cities, $industries, $languages): void {
                $company = Company::query()->whereKey($row->id)->whereHas('user', fn ($query) => $query->employers()->accountAvailable()->where('is_demo', true))
                    ->lockForUpdate()->first();
                if (! $company) {
                    return;
                }
                $page = url('/companies/'.rawurlencode($company->slug));
                // This was the original Faker website on Tech Corp before company media changed its timestamp.
                if ($company->slug === 'tech-corp' && $company->website === 'http://leuschke.net/'
                    && $company->user()->where('email', config('identity.development_sign_in.employer.email'))->exists()) {
                    $company->update(['website' => $page]);
                }
                $profile = $company->publicProfile()->lockForUpdate()->firstOrNew();
                if ($profile->demo_profile_seeded_at !== null) {
                    return;
                }
                $index = hexdec(substr(hash('sha256', $company->slug), 0, 6));
                $office = self::OFFICES[$company->slug === 'tech-corp' ? 0 : $index % count(self::OFFICES)];
                [$industry, $summary, $products, $mission] = self::SECTORS[DevelopmentImagesSeeder::scene($company)];
                $reference = $industries->get($industry);
                $founded = $profile->founded_year ?? (2000 + $index % 17);
                $count = $profile->employee_count ?? (12 + $index % 110);
                $factoryCopy = FactoryCompanyCopy::isPlaceholder($company->description) && ! $profile->description_document;
                if (blank($company->description) || $factoryCopy) {
                    $company->description = $company->name.'. '.$summary.' '.$products."\n\n".$mission;
                }
                if (blank($company->website) || ($factoryCopy && $company->getRawOriginal('updated_at') === $company->getRawOriginal('created_at'))) {
                    $company->website = $page;
                }
                if ($company->isDirty()) {
                    $company->save();
                }

                $defaults = [
                    'short_description' => $summary, 'products_services' => $products, 'mission' => $mission,
                    'history' => "Veiklą pradėjome {$founded} m. su pirmuoju vietos klientu. Iš pradžių dirbome vienoje komandoje, o šiandien projektus įgyvendina kelių sričių specialistai.",
                    'culture' => 'Kiekvieną savaitę aptariame klientų atsiliepimus. Pasiūlymus gali teikti visi kolegos, o naujokams per bandomąjį laikotarpį padeda mentorius.',
                    'work_conditions' => 'Darbo laiką ir vietą deriname pagal pareigas. Komandos savaitės pradžioje pasidalija užduotimis ir suplanuoja laiką susikaupti.',
                    'benefits' => 'Kolegoms skiriame mokymosi biudžetą, kompensuojame keliones viešuoju transportu ir suteikiame papildomą laisvą dieną savanorystei.',
                    'development' => 'Kartą per ketvirtį su vadovu aptariame asmeninius tikslus. Darbuotojai gali dalyvauti vidiniuose seminaruose ir išbandyti kitų komandų užduotis.',
                    'hiring_process' => 'Peržiūrime kandidatūrą, susitinkame trumpam pokalbiui ir supažindiname su būsima komanda. Po paskutinio pokalbio asmeniškai pranešame sprendimą.',
                    'founded_year' => $founded, 'employee_count' => $count,
                    'size' => match (true) {
                        $count < 10 => '0-9', $count < 50 => '10-49', $count < 250 => '50-249', default => '250-plus'
                    },
                    'company_languages' => $languages, 'careers_url' => $page.'?tab=jobs',
                    'public_email' => 'karjera@'.substr(trim(strtolower(preg_replace('/[^a-z0-9-]/i', '-', $company->slug)), '-'), 0, 62).'.example',
                    'linkedin_url' => 'https://www.linkedin.com/sharing/share-offsite/?url='.rawurlencode($page),
                    'facebook_url' => 'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($page),
                    'public_phone' => sprintf('+1 202 555 01%02d', $index % 100),
                    'office_hours' => 'Pirmadieniais–penktadieniais 9.00–17.00 val. Susitikimo laiką suderiname iš anksto.',
                    'accessibility_info' => 'Darbo pokalbyje galima dalyvauti nuotoliu. Jei reikalingas vertimas, subtitrai ar kita pagalba, apie tai galima pranešti atrankos komandai.',
                ];
                if (blank($profile->industry) && $profile->industry_id === null && $reference) {
                    $defaults['industry_id'] = $reference->id;
                    $defaults['industry'] = ReferenceCatalog::label($reference, 'lt');
                }
                if (blank($profile->public_address) && blank($profile->office_address) && blank($profile->country)
                    && blank($profile->country_code) && ! $profile->region_id && ! $profile->city_id
                    && $profile->office_latitude === null && $profile->office_longitude === null) {
                    [$name, $region, $square, $postal, $latitude, $longitude] = $office;
                    $city = $cities->get($region.'|'.$name);
                    if ($city) {
                        $defaults += ['country_code' => 'LT', 'region_id' => $city->region_id, 'city_id' => $city->id,
                            'public_address' => $square.', '.$name, 'postal_code' => $postal,
                            'office_latitude' => $latitude, 'office_longitude' => $longitude,
                            'arrival_instructions' => "Susitikimo vieta – {$square}, {$name}. Atvykę į aikštę susisiekite su atrankos komanda. Vietą ir laiką patvirtinsime kvietime."];
                    }
                }
                foreach ($defaults as $key => $value) {
                    if (blank($profile->{$key}) && filled($value)) {
                        $profile->{$key} = $value;
                    }
                }
                $profile->demo_profile_seeded_at = now();
                $profile->save();
            }, attempts: 3);
        }

        $this->call(DevelopmentImagesSeeder::class);
    }
}
