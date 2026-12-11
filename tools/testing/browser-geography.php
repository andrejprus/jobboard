<?php

return [
    'countries.json' => [
        ['code' => 'LT', 'code_alpha3' => 'LTU', 'name' => 'Lithuania', 'native_name' => 'Lietuva', 'phone_code' => '+370', 'labels' => ['en' => 'Lithuania']],
    ],
    'LT/regions.json' => [
        ['country_code' => 'LT', 'code' => 'LT-VL', 'name' => 'Vilniaus apskritis', 'type' => 'county',
            'source' => 'fixture', 'external_id' => 'VL', 'labels' => ['en' => 'Vilnius County']],
        ['country_code' => 'LT', 'code' => 'LT-SA', 'name' => 'Šiaulių apskritis', 'type' => 'county',
            'source' => 'fixture', 'external_id' => 'SA', 'labels' => ['en' => 'Šiauliai County']],
    ],
    'LT/cities.json' => [
        ['country_code' => 'LT', 'region_code' => 'LT-VL', 'name' => 'Vilnius', 'type' => 'city',
            'source' => 'fixture', 'external_id' => 'vilnius', 'latitude' => 54.6872, 'longitude' => 25.2797],
        ['country_code' => 'LT', 'region_code' => 'LT-SA', 'name' => 'Šiauliai', 'type' => 'city',
            'source' => 'fixture', 'external_id' => 'siauliai'],
    ],
];
