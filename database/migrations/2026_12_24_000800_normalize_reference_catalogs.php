<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('reference_entries', 'description_labels')) {
            Schema::table('reference_entries', fn (Blueprint $table) => $table->json('description_labels')->default('{}'));
        }

        DB::transaction(function (): void {
            $timestamp = now();
            foreach ($this->defaults() as $kind => $references) {
                $existing = DB::table('reference_entries')->where('kind', $kind)->pluck('sort_order', 'code');
                $codes = $existing->keys()->map(static fn (string|int $code): string => strtolower((string) $code));
                $sortOrder = $existing->isEmpty() ? 0 : $existing->max() + 1;

                $rows = [];
                foreach ($references as $code => [$name, $lt, $ru]) {
                    if ($codes->containsStrict($code)) {
                        continue;
                    }

                    $rows[] = [
                        'kind' => $kind, 'code' => $code, 'name' => $name,
                        'labels' => json_encode(['lt' => $lt, 'ru' => $ru], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'sort_order' => $sortOrder++, 'created_at' => $timestamp, 'updated_at' => $timestamp,
                    ];
                }

                DB::table('reference_entries')->insertOrIgnore($rows);
            }

            $this->linkNativeRows('categories', 'categories');
            $this->linkNativeRows('job_types', 'employment_types');
        });
    }

    public function down(): void
    {
        // Keep reference data because other records may have started using these IDs.
        Schema::table('reference_entries', fn (Blueprint $table) => $table->dropColumn('description_labels'));
    }

    private function linkNativeRows(string $table, string $kind): void
    {
        DB::table($table)->select(['id', 'slug', 'name', 'created_at', 'updated_at'])->chunkById(100,
            static function (Collection $native) use ($kind): void {
                $entries = $native->map(static fn (object $row): array => [
                    'kind' => $kind,
                    'code' => $row->slug,
                    'native_id' => $row->id,
                    'name' => $row->name,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ])->all();

                DB::table('reference_entries')->insertOrIgnore($entries);
            });
    }

    /** @return array<string, array<string, array{string, string, string}>> */
    private function defaults(): array
    {
        return [
            'languages' => [
                'ru' => ['Russian', 'Rusų', 'Русский'],
                'pl' => ['Polish', 'Lenkų', 'Польский'],
                'uk' => ['Ukrainian', 'Ukrainiečių', 'Украинский'],
                'de' => ['German', 'Vokiečių', 'Немецкий'],
                'fr' => ['French', 'Prancūzų', 'Французский'],
                'es' => ['Spanish', 'Ispanų', 'Испанский'],
                'it' => ['Italian', 'Italų', 'Итальянский'],
                'pt' => ['Portuguese', 'Portugalų', 'Португальский'],
            ],
            'currencies' => [
                'pln' => ['Polish złoty', 'Lenkijos zlotas', 'Польский злотый'],
                'czk' => ['Czech koruna', 'Čekijos krona', 'Чешская крона'],
                'dkk' => ['Danish krone', 'Danijos krona', 'Датская крона'],
                'nok' => ['Norwegian krone', 'Norvegijos krona', 'Норвежская крона'],
                'sek' => ['Swedish krona', 'Švedijos krona', 'Шведская крона'],
                'chf' => ['Swiss franc', 'Šveicarijos frankas', 'Швейцарский франк'],
                'uah' => ['Ukrainian hryvnia', 'Ukrainos grivina', 'Украинская гривна'],
                'cad' => ['Canadian dollar', 'Kanados doleris', 'Канадский доллар'],
                'aud' => ['Australian dollar', 'Australijos doleris', 'Австралийский доллар'],
                'jpy' => ['Japanese yen', 'Japonijos jena', 'Японская иена'],
                'kwd' => ['Kuwaiti dinar', 'Kuveito dinaras', 'Кувейтский динар'],
            ],
            'industries' => [
                'technology' => ['Information technology', 'Informacinės technologijos', 'Информационные технологии'],
                'healthcare' => ['Healthcare', 'Sveikatos priežiūra', 'Здравоохранение'],
                'manufacturing' => ['Manufacturing', 'Gamyba', 'Производство'],
                'education' => ['Education', 'Švietimas', 'Образование'],
                'finance' => ['Financial services', 'Finansinės paslaugos', 'Финансовые услуги'],
                'logistics' => ['Transport and logistics', 'Transportas ir logistika', 'Транспорт и логистика'],
                'hospitality' => ['Hospitality', 'Svetingumo sektorius', 'Гостиничный и ресторанный бизнес'],
                'retail' => ['Retail', 'Mažmeninė prekyba', 'Розничная торговля'],
                'construction' => ['Construction', 'Statyba', 'Строительство'],
            ],
            'education_levels' => [
                'secondary' => ['Secondary education', 'Vidurinis išsilavinimas', 'Среднее образование'],
                'vocational' => ['Vocational education', 'Profesinis išsilavinimas', 'Профессиональное образование'],
                'bachelor' => ["Bachelor's degree", 'Bakalauro laipsnis', 'Бакалавриат'],
                'master' => ["Master's degree", 'Magistro laipsnis', 'Магистратура'],
                'doctorate' => ['Doctorate', 'Daktaro laipsnis', 'Докторская степень'],
            ],
            'experience_levels' => [
                'entry' => ['Entry level', 'Pradinis lygis', 'Начальный уровень'],
                'junior' => ['Junior', 'Jaunesnysis specialistas', 'Младший специалист'],
                'mid' => ['Mid-level', 'Vidutinio lygio specialistas', 'Специалист среднего уровня'],
                'senior' => ['Senior', 'Vyresnysis specialistas', 'Старший специалист'],
                'lead' => ['Lead', 'Vadovaujantis specialistas', 'Ведущий специалист'],
                'manager' => ['Manager', 'Vadovas', 'Руководитель'],
                'executive' => ['Executive', 'Aukščiausio lygio vadovas', 'Высшее руководство'],
            ],
            'contract_types' => [
                'permanent' => ['Permanent', 'Neterminuota sutartis', 'Бессрочный договор'],
                'fixed_term' => ['Fixed-term', 'Terminuota sutartis', 'Срочный договор'],
                'temporary' => ['Temporary', 'Laikina sutartis', 'Временный договор'],
                'independent' => ['Independent contract', 'Paslaugų sutartis', 'Договор оказания услуг'],
                'apprenticeship' => ['Apprenticeship', 'Pameistrystės sutartis', 'Ученический договор'],
            ],
            'benefits' => [
                'health_insurance' => ['Health insurance', 'Sveikatos draudimas', 'Медицинское страхование'],
                'additional_paid_leave' => ['Additional paid leave', 'Papildomos mokamos atostogos', 'Дополнительный оплачиваемый отпуск'],
                'professional_development' => ['Professional development', 'Profesinis tobulėjimas', 'Профессиональное развитие'],
                'commuter_support' => ['Commuter support', 'Kelionės į darbą kompensavimas', 'Компенсация проезда'],
            ],
            'rejection_reasons' => [
                'requirements_not_met' => ['Role requirements not met', 'Neatitinka pareigybės reikalavimų', 'Требования вакансии не выполнены'],
                'position_filled' => ['Position filled', 'Darbo vieta užimta', 'Вакансия закрыта наймом'],
                'other' => ['Other', 'Kita priežastis', 'Другая причина'],
            ],
        ];
    }
};
