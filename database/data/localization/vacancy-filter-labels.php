<?php

$entry = static function (string $values): array {
    $labels = array_combine(['en', 'lt', 'lv', 'et', 'ru', 'pl', 'uk', 'de', 'fr', 'es', 'it', 'pt'], explode('|', $values));

    return ['name' => $labels['en'], 'labels' => $labels];
};

$licences = [];
foreach (['AM', 'A1', 'A2', 'A', 'B1', 'B', 'BE', 'C1', 'C1E', 'C', 'CE', 'D1', 'D1E', 'D', 'DE'] as $class) {
    $licences['driving-licence-'.strtolower($class)] = $entry(
        "Category $class driving licence|$class kategorijos vairuotojo pažymėjimas|$class kategorijas autovadītāja apliecība|$class-kategooria juhiluba|Водительские права категории $class|Prawo jazdy kat. $class|Посвідчення водія категорії $class|Führerschein Klasse $class|Permis de conduire de catégorie $class|Permiso de conducir de categoría $class|Patente di categoria $class|Carta de condução da categoria $class"
    );
}

return [
    'languages' => [
        'sv' => $entry('Swedish|Švedų|Zviedru|Rootsi|Шведский|Szwedzki|Шведська|Schwedisch|Suédois|Sueco|Svedese|Sueco'),
        'fi' => $entry('Finnish|Suomių|Somu|Soome|Финский|Fiński|Фінська|Finnisch|Finnois|Finés|Finlandese|Finlandês'),
        'no' => $entry('Norwegian|Norvegų|Norvēģu|Norra|Норвежский|Norweski|Норвезька|Norwegisch|Norvégien|Noruego|Norvegese|Norueguês'),
        'da' => $entry('Danish|Danų|Dāņu|Taani|Датский|Duński|Данська|Dänisch|Danois|Danés|Danese|Dinamarquês'),
    ],
    'benefits' => [
        'meals-provided' => $entry('Meals provided|Maitinimas|Nodrošināta ēdināšana|Toitlustus|Питание за счёт работодателя|Zapewnione posiłki|Харчування від роботодавця|Verpflegung gestellt|Repas fournis|Comidas incluidas|Pasti inclusi|Refeições incluídas'),
    ],
    'certifications' => [
        ...$licences,
        'code-95' => $entry('Driver CPC (Code 95)|Vairuotojo profesinė kvalifikacija (95 kodas)|Vadītāja profesionālā kvalifikācija (95. kods)|Autojuhi kutsepädevus (kood 95)|Квалификация водителя (код 95)|Kwalifikacja kierowcy (kod 95)|Кваліфікація водія (код 95)|Berufskraftfahrerqualifikation (Schlüsselzahl 95)|Qualification de conducteur (code 95)|Cualificación del conductor (código 95)|Qualificazione del conducente (codice 95)|Qualificação do motorista (código 95)'),
        'adr' => $entry('ADR driver certificate|ADR vairuotojo pažymėjimas|ADR vadītāja apliecība|ADR-tunnistus|Свидетельство водителя ADR|Zaświadczenie ADR|Свідоцтво водія ADR|ADR-Bescheinigung|Certificat ADR|Certificado ADR|Certificato ADR|Certificado ADR'),
        'forklift-licence' => $entry('Forklift operator certificate|Krautuvo vairuotojo pažymėjimas|Iekrāvēja vadītāja apliecība|Tõstukijuhi tunnistus|Удостоверение водителя погрузчика|Uprawnienia na wózki widłowe|Посвідчення водія навантажувача|Staplerschein|Certificat de cariste|Carné de carretillero|Patentino per carrelli elevatori|Certificado de operador de empilhador'),
    ],
];
