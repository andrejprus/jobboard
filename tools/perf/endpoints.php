<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Endpoint manifest for tools/perf/measure.php.
 *
 * Returns a function that receives the dataset context (see tools/perf/dataset.php) and
 * returns the list of endpoint definitions. Every entry has:
 *
 *   name     stable id used by compare.php to pair the before and after rows (never rename)
 *   method   GET|POST|PUT|DELETE
 *   path     today's path, e.g. '/api/jobs'
 *   path_v1  the future '/api/v1/...' path; null until the refactor ships it. With
 *            --api=v1 the runner uses path_v1 and SKIPS entries where it is still null.
 *   actor    guest | employer | seeker (which Sanctum token is sent as a Bearer header)
 *   token    optional override of the token key: employer_light | seeker_light
 *   query    array of query-string parameters (GET), or null
 *   body     array sent as a JSON body (or as multipart fields when 'files' is set), or null
 *   files    optional closure returning fresh UploadedFile::fake() instances for every run
 *   setup    optional closure run inside the request's transaction BEFORE measuring
 *   expect   the status a healthy endpoint returns; any other status is flagged
 *   write    true when the request changes data (informational; every request, reads
 *            included, runs inside a transaction that is rolled back)
 *   note     what the entry exercises
 *
 * Optional 'query_v1' / 'body_v1' replace query / body when --api=v1 is used and the
 * versioned API changes the parameter names.
 *
 * Context values (ids, slugs, search words) come from the dataset, so the manifest
 * contains no magic numbers; keep the entry names stable between the before and after runs.
 */
return static function (array $ctx): array {
    $employer = $ctx['employer'];
    $seeker = $ctx['seeker'];
    $search = $ctx['search'];
    $ownedJob = $ctx['owned_job'];
    $skills = $ctx['skill_ids'];
    $notifications = '/api/v1/employer/notifications';
    $unread = ['pagination' => 'cursor', 'unread' => 1, 'limit' => 30];

    $get = static fn (string $name, ?string $path, string $actor, ?array $query, string $note, ?string $pathV1 = null): array => [
        'name' => $name, 'method' => 'GET', 'path' => $path, 'path_v1' => $pathV1, 'actor' => $actor,
        'query' => $query, 'body' => null, 'expect' => 200, 'write' => false, 'note' => $note,
    ];

    $write = static fn (string $name, string $method, string $path, string $actor, ?array $body, int $expect, string $note, array $extra = []): array => [
        'name' => $name, 'method' => $method, 'path' => $path, 'path_v1' => null, 'actor' => $actor,
        'query' => null, 'body' => $body, 'expect' => $expect, 'write' => true, 'note' => $note,
    ] + $extra;

    return [
        // ---------------------------------------------------------------- public
        $get('jobs.index', '/api/jobs', 'guest', null, 'job list, page 1 (10 per page, relations eager loaded)', '/api/v1/public/jobs'),
        $get('jobs.index.page-100', '/api/jobs', 'guest', ['page' => 100], 'deep pagination (OFFSET 990)', '/api/v1/public/jobs'),
        $get('jobs.index.search', '/api/jobs', 'guest', ['search' => $search['word']], 'single-word LIKE search over title, description and company name', '/api/v1/public/jobs'),
        $get('jobs.index.boolean', '/api/jobs', 'guest', ['search' => $search['boolean']], 'Boolean search (AND) over title, description and company name', '/api/v1/public/jobs'),
        $get('jobs.index.category', '/api/jobs', 'guest', ['category_id' => $ctx['category_id']], 'filter by category_id', '/api/v1/public/jobs'),
        $get('jobs.index.type', '/api/jobs', 'guest', ['type' => $ctx['job_type_id']], 'filter by job type id', '/api/v1/public/jobs'),
        $get('jobs.index.combined', '/api/jobs', 'guest', ['search' => $search['word'], 'category_id' => $ctx['category_id'], 'type' => $ctx['job_type_id']], 'search + category + type together', '/api/v1/public/jobs'),
        $get('jobs.show', '/api/jobs/'.$ctx['job']['slug'], 'guest', null, 'job detail by slug (hot job: most applications)', '/api/v1/public/jobs/'.$ctx['job']['slug']),
        $get('companies.index', '/api/companies', 'guest', null, 'company list with active-job counts, page 1', '/api/v1/public/companies'),
        $get('companies.show', '/api/companies/'.$employer['company']['slug'], 'guest', null, 'company detail with all its active jobs in the legacy response', '/api/v1/public/companies/'.$employer['company']['slug']),
        $get('categories.index', '/api/categories', 'guest', null, 'all categories', '/api/v1/public/categories'),
        $get('job-types.index', '/api/job-types', 'guest', null, 'all job types', '/api/v1/public/job-types'),

        // ---------------------------------------------------------------- authenticated reads
        $get('user.employer', '/api/user', 'employer', null, 'current user with company and skills'),
        $get('user.seeker', '/api/user', 'seeker', null, 'current user with company and skills'),
        $get('conversations.index.employer', '/api/conversations', 'employer', null, 'employer conversations with latest message each', '/api/v1/employer/messages'),
        $get('conversations.index.seeker', '/api/conversations', 'seeker', null, 'seeker conversations with latest message each', '/api/v1/candidate/messages'),
        $get('conversations.show', '/api/conversations/'.$ctx['conversation']['id'], 'employer', null, 'hot conversation ('.$ctx['conversation']['messages'].' fixture messages)', '/api/v1/employer/messages/'.$ctx['conversation']['id'].'/history'),
        $get('skills.search', '/api/skills', 'seeker', ['query' => 'a'], 'skill autocomplete (LIKE, limit 20)'),
        $get('employer.applications', '/api/employer/applications', 'employer', null, 'applications for the busiest employer', '/api/v1/employer/applications'),
        $get('employer.notifications.unfiltered', null, 'employer', ['pagination' => 'cursor', 'limit' => 30], 'recruitment feed without the unread filter', $notifications),
        $get('employer.notifications.unread', null, 'employer', $unread, 'unread recruitment feed for the busiest company', $notifications),
        $get('employer.notifications.unread.light', null, 'employer', $unread, 'unread recruitment feed for the smallest fixture company', $notifications) + ['token' => 'employer_light'],
        $get('seeker.applications', '/api/seeker/applications', 'seeker', null, 'applications for the busiest seeker', '/api/v1/candidate/applications'),
        $get('seeker.applications.for-job', null, 'seeker', ['job_id' => $seeker['applied_job_id']], 'application lookup for a specific vacancy', '/api/v1/candidate/applications'),
        $get('candidates.search', '/api/candidates', 'employer', ['search' => $search['candidate']], 'candidate text search over name, email and skills', '/api/v1/employer/candidate-search'),
        $get('candidates.boolean', '/api/candidates', 'employer', ['search' => $search['boolean']], 'candidate Boolean search over name, email and skills', '/api/v1/employer/candidate-search'),
        $get('candidates.skills', '/api/candidates', 'employer', ['skills' => [$skills['php'], $skills['laravel']]], 'candidates having any of two skills, best match first', '/api/v1/employer/candidate-search'),
        $get('candidates.search+skills', '/api/candidates', 'employer', ['search' => $search['candidate'], 'skills' => [$skills['php'], $skills['laravel']]], 'candidate text search combined with a skills filter', '/api/v1/employer/candidate-search'),
        $get('jobs.matches', '/api/jobs/'.$ownedJob['matches'].'/matches', 'employer', null, 'seekers matching the skills of an owned job'),
        $get('alerts.index', '/api/alerts', 'employer', null, 'resume alerts of the employer'),

        // ---------------------------------------------------------------- writes (rolled back)
        $write('jobs.store', 'POST', '/api/jobs', 'employer', [
            'title' => 'Perf Test Engineer', 'company_name' => $employer['company']['name'], 'description' => "Measure things.\n\nThen measure them again.",
            'location' => 'Remote', 'salary_range' => '$80,000 - $100,000', 'category_id' => $ctx['category_id'], 'job_type_id' => $ctx['job_type_id'],
            'skills' => $skills['profile'],
        ], 201, 'create a job with 8 skills'),
        $write('jobs.update', 'PUT', '/api/jobs/'.$ownedJob['update'], 'employer', [
            'title' => 'Perf Test Engineer (updated)', 'description' => 'Updated description.', 'status' => 'active', 'skills' => $skills['profile'],
        ], 200, 'update an owned job and replace its skills'),
        $write('jobs.destroy', 'DELETE', '/api/jobs/'.$ownedJob['delete'], 'employer', null, 200, 'delete an owned job (cascades to its applications)'),
        $write('jobs.apply', 'POST', '/api/jobs/'.$ctx['apply_job_id'].'/apply', 'seeker', ['cover_letter' => 'Perf test application.'], 201, 'apply with a fake 200 KB PDF resume; the employer mail goes to the array mailer', [
            'token' => 'seeker_light',
            'files' => static fn (): array => ['resume' => UploadedFile::fake()->create('resume.pdf', 200, 'application/pdf')],
        ]),
        $write('companies.store', 'POST', '/api/companies', 'employer', [
            'name' => 'Perf Test Company', 'description' => 'Created by the harness.', 'website' => 'https://perf.example.test',
        ], 201, 'create a company for an employer (the setup step deletes the light employer\'s company inside the rolled-back transaction)', [
            'token' => 'employer_light',
            'setup' => static function (array $ctx): void {
                DB::table('companies')->where('user_id', $ctx['employer_light']['id'])->delete();
            },
        ]),
        $write('companies.update', 'PUT', '/api/companies/'.$employer['company']['id'], 'employer', ['description' => 'Updated by the harness.'], 200, 'update the employer\'s own company'),
        $write('chat.send', 'POST', '/api/conversations/'.$ctx['conversation']['id'].'/messages', 'seeker', ['content' => 'Perf test message.'], 201, 'post a message (touches the conversation)'),
        $write('chat.start', 'POST', '/api/conversations', 'employer', [
            'seeker_id' => $ctx['new_conversation']['seeker_id'], 'job_listing_id' => $ctx['new_conversation']['job_listing_id'], 'message' => 'Perf test opener.',
        ], 201, 'employer starts a new conversation with a seeker'),
        $write('skills.store', 'POST', '/api/skills', 'seeker', ['name' => 'Perf Test Skill'], 201, 'create a new unique skill'),
        $write('profile.skills', 'POST', '/api/profile/skills', 'seeker', ['skills' => $skills['profile']], 200, 'replace the seeker\'s skills with 8 ids'),
        $write('alerts.store', 'POST', '/api/alerts', 'employer', [
            'name' => 'Perf alert', 'keywords' => $search['boolean'], 'search_criteria' => ['search' => $search['boolean'], 'skills' => [$skills['php'], $skills['laravel']]],
        ], 201, 'create a resume alert'),
        $write('alerts.destroy', 'DELETE', '/api/alerts/'.$ctx['alert_id'], 'employer', null, 204, 'delete an owned resume alert'),
        array_replace($write('employer.notifications.read-all', 'PATCH', $notifications.'/read-all', 'employer', null, 200, 'mark visible updates read for the busiest company'), ['path_v1' => $notifications.'/read-all']),
        array_replace($write('employer.notifications.read-all.light', 'PATCH', $notifications.'/read-all', 'employer', null, 200, 'mark visible updates read for the smallest fixture company'), ['path_v1' => $notifications.'/read-all', 'token' => 'employer_light']),
        $write('auth.register', 'POST', '/api/register', 'guest', [
            'name' => 'Perf Newcomer', 'email' => 'perf.newcomer@perf.example.test', 'password' => 'password', 'password_confirmation' => 'password', 'role' => 'employer',
        ], 201, 'register an employer (creates user, company and token)'),
        $write('auth.login', 'POST', '/api/login', 'guest', ['email' => $ctx['login']['email'], 'password' => $ctx['login']['password']], 200, 'log in (bcrypt cost pinned to 4) and issue a token'),
        $write('auth.logout', 'POST', '/api/logout', 'seeker', null, 200, 'log out (deletes the current token)'),
    ];
};
