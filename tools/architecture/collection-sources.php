<?php

// API collections whose SQL now lives outside HTTP controllers.
return [
    'app/Queries/Applications/LegacyApplications.php' => ['seekerApplications', 'employerJobs'],
    'app/Queries/CompanyTeams/CompanyTeam.php' => ['eligible'],
    'app/Queries/Jobs/JobFormQuery.php' => ['options'],
    'app/Queries/Notifications/ResumeAlerts.php' => ['paginate'],
    'app/Queries/Resumes/CandidateResumes.php' => ['page'],
    'app/Queries/Resumes/EmployerResumeGrants.php' => ['forCandidate'],
    'app/Services/Localization/ManagedLanguage.php' => ['publicCatalog'],
];
