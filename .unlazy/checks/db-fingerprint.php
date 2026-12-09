<?php
// Prints "count:max(id)" for each application table of the given SQLite file (sessions/cache excluded).
$db = new PDO('sqlite:'.$argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$out = [];
foreach (['users', 'companies', 'categories', 'job_types', 'job_listings', 'applications', 'skills', 'skill_user', 'job_skill', 'conversations', 'messages', 'resume_alerts', 'migrations'] as $t) {
    $out[$t] = $db->query("SELECT count(*) || ':' || coalesce(max(id), 0) FROM \"{$t}\"")->fetchColumn();
}
echo json_encode($out);
