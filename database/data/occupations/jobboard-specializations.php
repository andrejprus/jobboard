<?php

return [
    'certifications' => [
        'istqb-ctfl' => 'ISTQB Certified Tester Foundation Level',
        'cka' => 'Certified Kubernetes Administrator',
        'ckad' => 'Certified Kubernetes Application Developer',
        'ccna' => 'Cisco Certified Network Associate',
        'power-platform-developer' => 'Microsoft Certified: Power Platform Developer Associate',
        'aws-saa' => 'AWS Certified Solutions Architect - Associate',
        'aws-dea' => 'AWS Certified Data Engineer - Associate',
        'pmi-pmp' => 'Project Management Professional (PMP)',
        'pmi-capm' => 'Certified Associate in Project Management (CAPM)',
        'ascm-cpim' => 'Certified in Planning and Inventory Management (CPIM)',
        'ascm-cscp' => 'Certified Supply Chain Professional (CSCP)',
        'ascm-cltd' => 'Certified in Logistics, Transportation and Distribution (CLTD)',
        'nebosh-igc' => 'NEBOSH International General Certificate in Occupational Health and Safety',
    ],
    'occupations' => [
        'software-specializations' => [
            'esco' => 'f2b15a0e-e65a-438a-affb-29b9d50b77d1',
            'positions' => [
                'power-platform-developer' => ['en' => 'Power Platform developer', 'lt' => 'Power Platform programuotojas', 'ru' => 'Разработчик Power Platform'],
                'low-code-developer' => ['en' => 'Low-code application developer', 'lt' => 'Žemo kodo programų kūrėjas', 'ru' => 'Разработчик low-code приложений'],
            ],
            'position_certifications' => ['power-platform-developer' => ['power-platform-developer']],
        ],
        'cloud-devops-specializations' => [
            'esco' => 'cc867bee-ab5c-427f-9244-f7a204d9574b',
            'positions' => [
                'site-reliability-engineer' => ['en' => 'Site reliability engineer', 'lt' => 'Sistemų patikimumo inžinierius', 'ru' => 'Инженер по надёжности систем'],
                'platform-engineer' => ['en' => 'Platform engineer', 'lt' => 'Platformos inžinierius', 'ru' => 'Инженер платформы'],
                'mlops-engineer' => ['en' => 'MLOps engineer', 'lt' => 'MLOps inžinierius', 'ru' => 'MLOps-инженер'],
            ],
            'position_certifications' => ['platform-engineer' => ['cka']],
        ],
        'backend-developer' => [
            'esco' => 'f2b15a0e-e65a-438a-affb-29b9d50b77d1',
            'branch' => 'software-development--backend-development',
            'also_in' => ['software-development--api-development', 'software-development--web-development'],
            'labels' => ['en' => 'Backend developer', 'lt' => 'Serverio dalies programuotojas', 'ru' => 'Бэкенд-разработчик'],
            'positions' => [
                'laravel-developer' => ['en' => 'Laravel developer', 'lt' => 'Laravel programuotojas', 'ru' => 'Laravel-разработчик'],
                'symfony-developer' => ['en' => 'Symfony developer', 'lt' => 'Symfony programuotojas', 'ru' => 'Symfony-разработчик'],
                'php-developer' => ['en' => 'PHP developer', 'lt' => 'PHP programuotojas', 'ru' => 'PHP-разработчик'],
                'nodejs-developer' => ['en' => 'Node.js developer', 'lt' => 'Node.js programuotojas', 'ru' => 'Node.js-разработчик'],
                'python-backend-developer' => ['en' => 'Python backend developer', 'lt' => 'Python serverio dalies programuotojas', 'ru' => 'Бэкенд-разработчик на Python'],
            ],
            'certifications' => ['ckad'],
            'skills' => ['4350c38d-0fe9-4ca7-bab9-40ed7f72b04f', '598de5b0-5b58-4ea7-8058-a4bc4d18c742'],
        ],
        'frontend-developer' => [
            'esco' => 'c40a2919-48a9-40ea-b506-1f34f693496d',
            'branch' => 'software-development--frontend-development',
            'also_in' => ['software-development--web-development'],
            'labels' => ['en' => 'Frontend developer', 'lt' => 'Sąsajos programuotojas', 'ru' => 'Фронтенд-разработчик'],
            'positions' => [
                'vue-developer' => ['en' => 'Vue developer', 'lt' => 'Vue programuotojas', 'ru' => 'Vue-разработчик'],
                'react-developer' => ['en' => 'React developer', 'lt' => 'React programuotojas', 'ru' => 'React-разработчик'],
                'angular-developer' => ['en' => 'Angular developer', 'lt' => 'Angular programuotojas', 'ru' => 'Angular-разработчик'],
            ],
            'skills' => ['3cd569a2-4f88-4c1e-9995-8dce8c5e51a7', '69bbd53f-fbb0-4476-b4b2-ef7844464e28'],
        ],
        'mobile' => [
            'esco' => '2ed56c3f-61d6-4f7e-9ef8-8849eb102e4c',
            'also_in' => ['software-development--mobile-development', 'software-development--android-development', 'software-development--ios-development'],
            'positions' => [
                'android-developer' => ['en' => 'Android developer', 'lt' => 'Android programuotojas', 'ru' => 'Android-разработчик'],
                'ios-developer' => ['en' => 'iOS developer', 'lt' => 'iOS programuotojas', 'ru' => 'iOS-разработчик'],
                'flutter-developer' => ['en' => 'Flutter developer', 'lt' => 'Flutter programuotojas', 'ru' => 'Flutter-разработчик'],
                'kotlin-multiplatform-developer' => ['en' => 'Kotlin Multiplatform developer', 'lt' => 'Kotlin Multiplatform programuotojas', 'ru' => 'Разработчик Kotlin Multiplatform'],
            ],
        ],
        'electrical' => [
            'esco' => '33960bab-4423-4808-af6c-ec2b485dba41',
            'also_in' => ['skilled-trades-maintenance--electrical-trades'],
        ],
        'plumbing' => [
            'esco' => 'ed3cf43d-c2c1-4c46-82fc-1375e27e0290',
            'also_in' => ['skilled-trades-maintenance--plumbing-trades'],
        ],
        'cloud' => [
            'esco' => '781a6350-e686-45b9-b075-e4c8d5a05ff7',
            'also_in' => ['it-infrastructure--cloud-engineering'],
            'certifications' => ['cka', 'ckad'],
        ],
        'data-science' => [
            'esco' => '258e46f9-0075-4a2e-adae-1ff0477e0f30',
            'also_in' => ['artificial-intelligence-data--data-science'],
        ],
        'testing' => [
            'esco' => '106f79e4-6264-45f1-9e7a-297435cd684b',
            'certifications' => ['istqb-ctfl'],
        ],
        'cloud-architect' => [
            'esco' => '2fb96c6c-8d0b-4ef0-b1ee-3e493305e4eb',
            'certifications' => ['aws-saa'],
        ],
        'data-engineer' => [
            'esco' => '2079755f-d809-49e6-8037-4de6180e54c0',
            'certifications' => ['aws-dea'],
        ],
        'project-manager' => [
            'esco' => 'bea99fea-0383-4c63-b944-70d4799de2c5',
            'certifications' => ['pmi-pmp', 'pmi-capm'],
        ],
        'ict-project-manager' => [
            'esco' => '8b6388a4-4904-471b-9331-d3b1211f5525',
            'certifications' => ['pmi-pmp', 'pmi-capm'],
        ],
        'supply-chain-manager' => [
            'esco' => 'aacc3918-b5d3-484b-9480-5d29aa550d74',
            'certifications' => ['ascm-cpim', 'ascm-cscp'],
        ],
        'logistics-analyst' => [
            'esco' => '51cd3a7a-eae6-4dc6-9f24-179d7ec6d230',
            'certifications' => ['ascm-cltd'],
        ],
        'health-safety-officer' => [
            'esco' => '789517fb-95ee-43d1-9530-c2860be1a439',
            'certifications' => ['nebosh-igc'],
        ],
    ],
];
