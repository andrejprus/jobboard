<?php

// API collections whose SQL now lives outside HTTP controllers.
return [
    'app/Queries/Applications/LegacyApplications.php' => ['seekerApplications'],
    'app/Queries/CompanyTeams/CompanyTeam.php' => ['eligible'],
    'app/Queries/Jobs/JobFormQuery.php' => ['options'],
    'app/Queries/Notifications/ResumeAlerts.php' => ['for'],
    'app/Queries/Resumes/CandidateResumes.php' => ['all'],
    'app/Queries/Resumes/EmployerResumeGrants.php' => ['forCandidate'],
    'app/Services/Localization/ManagedLanguage.php' => ['publicCatalog'],
];
