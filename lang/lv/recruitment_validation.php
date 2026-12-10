<?php

return [
    'pipeline' => [
        'closing_reason' => 'Izvēlieties aktīvu iemeslu slēgtam vai noraidītam pieteikumam.',
        'first_stage' => 'Pirmajā posmā pieteikumam jābūt statusā “Nosūtīts”.',
        'stage_in_use' => 'Pirms posma dzēšanas pārvietojiet visus kandidātus no šī posma.',
        'unknown_stage' => 'Izvēlieties šim uzņēmumam konfigurētu posmu.',
        'assignee' => 'Izvēlieties aktīvu personāla atlases speciālistu, kurš drīkst strādāt ar šo vakanci.',
        'transition' => 'Šis posms pašreizējam pieteikuma statusam nav pieejams.',
        'terminal' => 'Pieteikums ir slēgts, un to nevar pārvietot.',
        'withdrawn' => 'Šis pieteikums ir atsaukts.',
    ],
    'interview' => [
        'future_start' => 'Izvēlieties sākuma laiku nākotnē.',
        'invalid_period' => 'Intervijas beigu laikam jābūt vēlākam par sākuma laiku.',
        'completion_date' => 'Kā pabeigtas var atzīmēt tikai jau notikušas intervijas.',
        'closed' => 'Uz uzaicinājumu uz šo interviju vairs nevar atbildēt.',
        'organizer' => 'Izvēlieties aktīvu komandas dalībnieku, kurš drīkst strādāt ar šo vakanci.',
        'overlap' => 'Kandidātam vai organizatoram šajā laikā jau ir ieplānota intervija.',
    ],
    'scorecard' => [
        'ratings' => 'Norādiet vienu vērtējumu katram veidnes kritērijam.',
        'template_category' => 'Izvēlieties šai vakanču kategorijai paredzētu vērtēšanas veidni.',
    ],
    'talent' => [
        'duplicate_list' => 'Saraksts ar šādu nosaukumu jau pastāv.',
        'candidate_visibility' => 'Kandidāts nav devis uzņēmumam piekļuvi šim profilam.',
    ],
    'team' => [
        'department' => 'Izvēlētajā uzņēmumā šī nodaļa nav pieejama.',
        'pending_invitation' => 'Šim kontam jau ir aktīvs uzaicinājums.',
        'invitation_unavailable' => 'Šis uzaicinājums vairs nav pieejams.',
        'transfer_target' => 'Izvēlieties aktīvu administratoru ar verificētu e-pasta adresi.',
        'employer_email' => 'Norādiet cita aktīva darba devēja konta e-pasta adresi.',
        'duplicate_member' => 'Šis konts jau ir uzņēmuma komandas dalībnieks.',
        'permissions' => 'Jūs nevarat deleģēt šīs atļaujas.',
        'company_jobs' => 'Piešķiriet tikai šī uzņēmuma vakances.',
    ],
    'task' => [
        'application_job' => 'Izvēlieties pieteikumu uz norādīto vakanci.',
        'unavailable_job' => 'Izvēlieties šajā uzņēmumā pieejamu vakanci.',
        'assigned_job' => 'Izvēlieties jums piešķirtu vakanci.',
        'assignee' => 'Izvēlieties komandas dalībnieku, kurš drīkst pārvaldīt šo uzdevumu.',
    ],
];
