<?php

namespace App\Support\Jobs;

use Illuminate\Support\Str;

final class SearchTerms
{
    private const TITLES = [
        ['software engineer', 'software developer', 'programmer', 'developer', 'программист', 'разработчик', 'инженер-программист', 'programmist', 'razrabotchik'],
        ['frontend developer', 'front-end developer', 'frontend engineer', 'фронтенд-разработчик', 'фронтенд разработчик', 'frontend razrabotchik'],
        ['backend developer', 'back-end developer', 'backend engineer', 'бэкенд-разработчик', 'бэкенд разработчик', 'backend razrabotchik'],
        ['qa engineer', 'quality assurance engineer', 'test engineer', 'тестировщик', 'инженер по тестированию', 'testirovshchik'],
        ['data analyst', 'аналитик данных', 'analitik dannykh'],
        ['product designer', 'дизайнер продукта', 'dizainer produkta'],
    ];

    private const CYRILLIC = [
        'shch' => 'щ', 'zh' => 'ж', 'kh' => 'х', 'ts' => 'ц', 'ch' => 'ч', 'sh' => 'ш', 'yo' => 'ё', 'yu' => 'ю', 'ya' => 'я',
        'a' => 'а', 'b' => 'б', 'v' => 'в', 'g' => 'г', 'd' => 'д', 'e' => 'е', 'z' => 'з', 'i' => 'и',
        'j' => 'й', 'k' => 'к', 'l' => 'л', 'm' => 'м', 'n' => 'н', 'o' => 'о', 'p' => 'п', 'r' => 'р',
        's' => 'с', 't' => 'т', 'u' => 'у', 'f' => 'ф', 'h' => 'х', 'c' => 'к', 'y' => 'ы', 'w' => 'в',
    ];

    /** @return list<string> */
    public static function expand(string $term): array
    {
        $key = mb_strtolower($term);
        $terms = [$term];
        foreach (self::TITLES as $titles) {
            if (in_array($key, $titles, true)) {
                $terms = [...$terms, ...$titles];
                break;
            }
        }

        $transliteration = Str::transliterate($term, '', true);
        if ($transliteration !== $term && preg_match('/[a-z]/i', $transliteration)) {
            $terms[] = $transliteration;
        }
        if (mb_strlen($term) >= 3 && preg_match('/\A[a-z0-9 -]+\z/', $key)) {
            $cyrillic = strtr($key, self::CYRILLIC);
            if (preg_match('/\p{Cyrillic}/u', $cyrillic) && ! preg_match('/[a-z]/', $cyrillic)) {
                $terms[] = $cyrillic;
            }
        }

        return array_values(array_unique($terms));
    }
}
