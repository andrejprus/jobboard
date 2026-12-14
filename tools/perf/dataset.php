<?php

declare(strict_types=1);

/**
 * Deterministic benchmark dataset for the job board performance harness.
 *
 * Included by tools/perf/measure.php (never loaded by the application). It
 *
 *   1. pins the environment the measurements run in (temporary SQLite file, array cache,
 *      array session, array mailer, sync queue, null log channel) BEFORE the app boots, so
 *      nothing ever touches database/database.sqlite or the project's storage/ directory;
 *   2. migrates a fresh temporary SQLite database through Artisan (migrate:fresh);
 *   3. fills it with fixed-seed rows via model and pivot queries in one transaction,
 *      chunked at 500 rows. Column values and identifiers are explicit for repeatability;
 *   4. returns a "context" array of named fixtures (tokens, ids, slugs) that
 *      tools/perf/endpoints.php uses to build requests.
 *
 * DATASET INVARIANTS - the "after" run MUST measure exactly the same data
 * ------------------------------------------------------------------------
 *   seed 20261209 (Random\Randomizer + Mt19937), frozen clock 2026-12-01 12:00:00 UTC.
 *   40 employers (users 1-40), each with one company; 800 seekers (users 41-840);
 *   8 categories; 6 job types; 120 skills; 1500 job listings (1200 active, 300 closed,
 *   0-8 skills each, average 4.0); seekers average 6 skills (0-12); 6000 applications
 *   (unique per job+user, mixed statuses, 'resumes/*.pdf' path strings only); 300
 *   conversations with 6000 messages (one hot conversation with 500 messages); 30
 *   resume alerts; 4 Sanctum personal access tokens. Every row gets an explicit id.
 *
 *   dataset.fingerprint (stored in the result JSON) hashes the invariant columns of
 *   every table; tools/perf/compare.php refuses to call two runs comparable when it
 *   differs. If a refactor adds a NOT NULL column without a default, this script fills
 *   it with a type default (0 / '' / '{}' / the frozen timestamp) and reports it in
 *   dataset.auto_filled; it never alters the values of the invariant columns. If a
 *   refactor RENAMES or DROPS a column or table listed below, fix this file once and
 *   record the change here, then re-run BOTH the before and after measurements.
 */

use App\Enums\Identity\UserRole;
use App\Enums\Jobs\JobStatus;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Notifications\ResumeAlert;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class PerfDataset
{
    public const SEED = 20261209;

    /** The frozen "now": data timestamps are derived from it and Carbon is frozen to it. */
    public const FIXED_NOW = '2026-12-01 12:00:00';

    public const PASSWORD = 'password';

    /** Pinned so login/register wall time measures the app, not bcrypt cost 12. */
    public const BCRYPT_ROUNDS = 4;

    public const SIZES = [
        'employers' => 40,
        'seekers' => 800,
        'categories' => 8,
        'job_types' => 6,
        'skills' => 120,
        'jobs' => 1500,
        'closed_jobs' => 300,
        'applications' => 6000,
        'conversations' => 300,
        'messages' => 6000,
        'hot_conversation_messages' => 500,
        'resume_alerts' => 30,
    ];

    private const CATEGORIES = ['Engineering', 'Design', 'Data & Analytics', 'DevOps & Infrastructure', 'Product & Management', 'Marketing & Content', 'Sales & Support', 'Finance & HR'];

    private const JOB_TYPES = ['Full-time', 'Part-time', 'Contract', 'Freelance', 'Internship', 'Temporary'];

    private const SKILLS = [
        'PHP', 'Laravel', 'Symfony', 'JavaScript', 'TypeScript', 'Vue.js', 'React', 'Angular', 'Svelte', 'Node.js',
        'Express', 'NestJS', 'Python', 'Django', 'Flask', 'FastAPI', 'Ruby', 'Rails', 'Java', 'Spring Boot',
        'Kotlin', 'Swift', 'Objective-C', 'C#', '.NET', 'ASP.NET', 'C++', 'C', 'Rust', 'Go',
        'Elixir', 'Phoenix', 'Scala', 'Haskell', 'Clojure', 'Perl', 'R', 'Julia', 'MATLAB', 'SQL',
        'MySQL', 'PostgreSQL', 'SQLite', 'MongoDB', 'Redis', 'Elasticsearch', 'Cassandra', 'DynamoDB', 'GraphQL', 'REST APIs',
        'gRPC', 'Docker', 'Kubernetes', 'Terraform', 'Ansible', 'AWS', 'Azure', 'Google Cloud', 'Linux', 'Bash',
        'Git', 'GitHub Actions', 'GitLab CI', 'Jenkins', 'Nginx', 'Apache', 'Tailwind CSS', 'Sass', 'Bootstrap', 'HTML',
        'CSS', 'Webpack', 'Vite', 'Jest', 'Vitest', 'PHPUnit', 'Cypress', 'Playwright', 'Selenium', 'Figma',
        'Sketch', 'Adobe XD', 'Photoshop', 'Illustrator', 'UX Research', 'UI Design', 'Product Management', 'Scrum', 'Agile', 'Kanban',
        'Jira', 'Confluence', 'Project Management', 'Data Analysis', 'Excel', 'Tableau', 'Power BI', 'Machine Learning', 'TensorFlow', 'PyTorch',
        'Pandas', 'NumPy', 'Spark', 'Airflow', 'Kafka', 'RabbitMQ', 'Microservices', 'Domain-Driven Design', 'TDD', 'CI/CD',
        'Security', 'OWASP', 'SEO', 'Content Marketing', 'Copywriting', 'Sales', 'Customer Support', 'Accounting', 'Recruiting', 'Technical Writing',
    ];

    /** [title, category index] */
    private const ROLES = [
        ['Backend Developer', 0], ['Frontend Developer', 0], ['Full Stack Engineer', 0], ['Mobile Developer', 0], ['QA Engineer', 0], ['Security Engineer', 0], ['Software Engineer', 0],
        ['Product Designer', 1], ['UX Researcher', 1], ['UI Designer', 1],
        ['Data Analyst', 2], ['Machine Learning Engineer', 2], ['Data Engineer', 2],
        ['DevOps Engineer', 3], ['Site Reliability Engineer', 3], ['Cloud Architect', 3],
        ['Product Manager', 4], ['Engineering Manager', 4], ['Project Manager', 4],
        ['Content Writer', 5], ['SEO Specialist', 5], ['Marketing Manager', 5],
        ['Sales Representative', 6], ['Customer Support Specialist', 6], ['Account Executive', 6],
        ['Accountant', 7], ['Recruiter', 7], ['HR Generalist', 7],
    ];

    private const SENIORITY = ['Junior', 'Mid-level', 'Senior', 'Lead', 'Principal', 'Staff', ''];

    private const LOCATIONS = [
        'Berlin, Germany', 'London, United Kingdom', 'Amsterdam, Netherlands', 'Paris, France', 'Madrid, Spain',
        'Lisbon, Portugal', 'Warsaw, Poland', 'Prague, Czechia', 'Dublin, Ireland', 'Stockholm, Sweden',
        'New York, USA', 'Austin, USA', 'San Francisco, USA', 'Toronto, Canada', 'Remote',
        'Remote (EU)', 'Remote (US)', 'Singapore', 'Sydney, Australia', 'Tel Aviv, Israel',
    ];

    private const FIRST_NAMES = ['Ava', 'Liam', 'Noah', 'Emma', 'Olivia', 'Mason', 'Sophia', 'Lucas', 'Mia', 'Ethan', 'Amelia', 'Logan', 'Harper', 'Elijah', 'Evelyn', 'James', 'Abigail', 'Benjamin', 'Ella', 'Henry', 'Chloe', 'Jack', 'Grace', 'Owen', 'Zoe', 'Leo', 'Nora', 'Isaac', 'Layla', 'Daniel'];

    private const LAST_NAMES = ['Anderson', 'Brooks', 'Carter', 'Diaz', 'Evans', 'Foster', 'Garcia', 'Hughes', 'Ibrahim', 'Jensen', 'Kim', 'Lopez', 'Meyer', 'Nguyen', 'Ortiz', 'Patel', 'Quinn', 'Rossi', 'Singh', 'Tanaka', 'Underwood', 'Vargas', 'Walker', 'Xu', 'Young', 'Zimmer', 'Novak', 'Haddad', 'Silva', 'Kowalski'];

    private const COMPANY_PREFIX = ['Bright', 'Nimbus', 'Vertex', 'Harbor', 'Quartz', 'Lumen', 'Cobalt', 'Summit', 'Northwind', 'Evergreen', 'Atlas', 'Pioneer', 'Orbit', 'Maple', 'Granite', 'Falcon', 'Aurora', 'Beacon', 'Cedar', 'Delta'];

    private const COMPANY_SUFFIX = ['Labs', 'Systems', 'Studio', 'Works', 'Group', 'Digital', 'Technologies', 'Partners', 'Software', 'Analytics'];

    private const STATUSES = ['pending' => 50, 'reviewed' => 25, 'rejected' => 15, 'hired' => 10];

    /** Number of skills per job, in percent: 0..8, mean 4.0. */
    private const JOB_SKILL_COUNT_WEIGHTS = [5, 8, 12, 16, 18, 16, 12, 8, 5];

    private static ?Randomizer $rng = null;

    /** @var array<string, string> */
    private static array $autoFilled = [];

    /** @var array{dir: string, db: string, uploads: string, views: string}|null */
    private static ?array $paths = null;

    // ------------------------------------------------------------------ environment

    /**
     * Create the temp working directory and pin every environment variable the run depends
     * on. Must be called BEFORE bootstrap/app.php is required. Variables are set in
     * putenv(), $_ENV and $_SERVER because Laravel's dotenv loader is immutable: it never
     * overrides a variable that already exists, so nothing in .env can win.
     *
     * @return array{dir: string, db: string, uploads: string, views: string}
     */
    public static function prepareEnvironment(): array
    {
        $dir = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'jobboard-perf-'.bin2hex(random_bytes(4));
        foreach ([$dir, $dir.DIRECTORY_SEPARATOR.'uploads', $dir.DIRECTORY_SEPARATOR.'views'] as $d) {
            if (! mkdir($d, 0700, true) && ! is_dir($d)) {
                throw new RuntimeException('Cannot create a temporary directory under sys_get_temp_dir().');
            }
        }
        $db = $dir.DIRECTORY_SEPARATOR.'perf.sqlite';
        touch($db);

        $vars = [
            'APP_ENV' => 'local',
            'APP_DEBUG' => 'true',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $db,
            'DB_URL' => '',
            'DB_FOREIGN_KEYS' => 'true',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'MAIL_MAILER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'BROADCAST_CONNECTION' => 'null',
            'LOG_CHANNEL' => 'null',
            'LOG_STACK' => 'null',
            'FILESYSTEM_DISK' => 'local',
            'VIEW_COMPILED_PATH' => $dir.DIRECTORY_SEPARATOR.'views',
            'BCRYPT_ROUNDS' => (string) self::BCRYPT_ROUNDS,
            'APP_MAINTENANCE_DRIVER' => 'file',
            'PULSE_ENABLED' => 'false',
            'TELESCOPE_ENABLED' => 'false',
        ];
        foreach ($vars as $name => $value) {
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        return self::$paths = ['dir' => $dir, 'db' => $db, 'uploads' => $dir.DIRECTORY_SEPARATOR.'uploads', 'views' => $dir.DIRECTORY_SEPARATOR.'views'];
    }

    /**
     * Abort unless the app is really pointed at the temporary database. Must be called
     * after the app booted and before migrate:fresh (which would drop every table).
     *
     * @param  array{dir: string, db: string, uploads: string, views: string}  $paths
     */
    public static function assertIsolated(array $paths): void
    {
        $connection = DB::connection();
        $name = (string) $connection->getDatabaseName();
        $live = realpath(database_path('database.sqlite'));
        $same = static fn (string $a, string $b): bool => $a === $b || (realpath($a) !== false && realpath($a) === realpath($b));

        if ($connection->getDriverName() !== 'sqlite' || ! $same($name, $paths['db'])) {
            throw new RuntimeException('Refusing to run: the default connection is not the temporary SQLite database (is the config cached?).');
        }
        if ($live !== false && $same($name, $live)) {
            throw new RuntimeException('Refusing to run: the temporary database resolves to database/database.sqlite.');
        }
    }

    /**
     * Remove the temp working directory (database, uploads, compiled views).
     */
    public static function cleanup(): void
    {
        if (self::$paths === null) {
            return;
        }
        $dir = self::$paths['dir'];
        self::$paths = null;
        try {
            DB::disconnect();
        } catch (Throwable) {
            // not booted, nothing to close
        }
        if (is_dir($dir)) {
            $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($items as $item) {
                $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($dir);
        }
    }

    // ------------------------------------------------------------------ build

    /**
     * Migrate a fresh database and insert the dataset. Returns the fixture context.
     *
     * @param  array{dir: string, db: string, uploads: string, views: string}  $paths
     * @return array<string, mixed>
     */
    public static function build(array $paths, int $jobScale = 1): array
    {
        self::assertIsolated($paths);
        $started = hrtime(true);
        self::$rng = new Randomizer(new Mt19937(self::SEED));
        self::$autoFilled = [];

        $code = Artisan::call('migrate:fresh', ['--force' => true]);
        if ($code !== 0) {
            throw new RuntimeException('migrate:fresh failed: '.Artisan::output());
        }

        $now = Carbon::parse(self::FIXED_NOW, 'UTC')->getTimestamp();
        $hash = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => self::BCRYPT_ROUNDS]);

        DB::connection()->disableQueryLog();
        $facts = DB::transaction(static fn (): array => self::insertAll($now, $hash, $jobScale));

        $ctx = self::buildContext($facts);
        $ctx['seed'] = self::SEED;
        $ctx['now'] = self::FIXED_NOW;
        $ctx['counts'] = self::counts();
        $ctx['fingerprint'] = self::fingerprint();
        $ctx['auto_filled'] = self::$autoFilled;
        $ctx['build_ms'] = round((hrtime(true) - $started) / 1e6, 1);

        return $ctx;
    }

    /**
     * @return array<string, mixed>
     */
    private static function insertAll(int $now, string $hash, int $jobScale): array
    {
        $ts = static fn (int $secondsAgo): string => gmdate('Y-m-d H:i:s', $now - $secondsAgo);
        $day = 86400;
        $sizes = self::SIZES;
        foreach (['jobs', 'closed_jobs', 'applications'] as $entry) {
            $sizes[$entry] *= $jobScale;
        }

        // --- users, companies, lookups
        $users = [];
        $companies = [];
        for ($i = 1; $i <= $sizes['employers']; $i++) {
            $created = $ts(self::int(200 * $day, 365 * $day));
            $users[] = ['id' => $i, 'name' => self::personName($i - 1, 'E'), 'email' => sprintf('employer%02d@perf.example.test', $i), 'password' => $hash, 'role' => 'employer', 'created_at' => $created, 'updated_at' => $created];
        }
        $combos = [];
        foreach (self::COMPANY_PREFIX as $p) {
            foreach (self::COMPANY_SUFFIX as $s) {
                $combos[] = "{$p} {$s}";
            }
        }
        $combos = self::$rng->shuffleArray($combos);
        for ($i = 1; $i <= $sizes['employers']; $i++) {
            $name = $combos[$i - 1];
            $companies[] = [
                'id' => $i, 'user_id' => $i, 'name' => $name, 'slug' => strtolower(str_replace(' ', '-', $name)).'-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'description' => "{$name} builds software and services for growing teams. We value clear writing, small iterations and honest feedback, and we hire people who like owning outcomes.",
                'logo' => 'https://cdn.example.test/logos/'.$i.'.png', 'website' => 'https://www.'.strtolower(str_replace(' ', '', $name)).'.example.test',
                'created_at' => $users[$i - 1]['created_at'], 'updated_at' => $users[$i - 1]['created_at'],
            ];
        }
        $seekerFirstId = $sizes['employers'] + 1;
        $seekerLastId = $sizes['employers'] + $sizes['seekers'];
        for ($i = $seekerFirstId; $i <= $seekerLastId; $i++) {
            $n = $i - $sizes['employers'];
            $created = $ts(self::int(1 * $day, 365 * $day));
            $users[] = ['id' => $i, 'name' => self::personName($n - 1, 'S'), 'email' => sprintf('seeker%03d@perf.example.test', $n), 'password' => $hash, 'role' => 'seeker', 'created_at' => $created, 'updated_at' => $created];
        }
        self::insert(new User, $users);
        self::insert(new Company, $companies);

        $categories = [];
        foreach (self::CATEGORIES as $i => $name) {
            $categories[] = ['id' => $i + 1, 'name' => $name, 'slug' => self::slug($name), 'created_at' => $ts(400 * $day), 'updated_at' => $ts(400 * $day)];
        }
        self::insert(new Category, $categories);
        $types = [];
        foreach (self::JOB_TYPES as $i => $name) {
            $types[] = ['id' => $i + 1, 'name' => $name, 'slug' => self::slug($name), 'created_at' => $ts(400 * $day), 'updated_at' => $ts(400 * $day)];
        }
        self::insert(new JobType, $types);
        $skills = [];
        foreach (self::SKILLS as $i => $name) {
            $skills[] = ['id' => $i + 1, 'name' => $name, 'created_at' => $ts(400 * $day), 'updated_at' => $ts(400 * $day)];
        }
        if (count($skills) !== $sizes['skills'] || count(array_unique(array_column($skills, 'name'))) !== $sizes['skills']) {
            throw new LogicException('The skill list must hold exactly '.$sizes['skills'].' unique names.');
        }
        self::insert(new Skill, $skills);

        // --- jobs (+ their skills)
        $closed = array_flip(array_slice(self::$rng->shuffleArray(range(0, $sizes['jobs'] - 1)), 0, $sizes['closed_jobs']));
        $jobs = [];
        $jobSkills = [];
        $jobCompany = [];
        $jobStatus = [];
        $jobCreated = [];
        $jobSkillRowId = 0;
        for ($j = 0; $j < $sizes['jobs']; $j++) {
            $jobId = $j + 1;
            $companyIdx = $j < $sizes['employers'] ? $j : self::skewed($sizes['employers']);
            $role = self::ROLES[self::int(0, count(self::ROLES) - 1)];
            $seniority = self::SENIORITY[self::int(0, count(self::SENIORITY) - 1)];
            $title = trim($seniority.' '.$role[0]);
            $location = self::LOCATIONS[self::int(0, count(self::LOCATIONS) - 1)];
            $ago = self::int(3600, 200 * $day);
            $created = $ts($ago);
            $skillCount = self::weighted(self::JOB_SKILL_COUNT_WEIGHTS);
            $picked = [];
            while (count($picked) < $skillCount) {
                $picked[self::skewed($sizes['skills'])] = true;
            }
            $skillIdx = array_keys($picked);
            $skillNames = array_map(static fn (int $k): string => self::SKILLS[$k], $skillIdx);
            foreach ($skillIdx as $k) {
                $jobSkills[] = ['id' => ++$jobSkillRowId, 'job_listing_id' => $jobId, 'skill_id' => $k + 1, 'created_at' => $created, 'updated_at' => $created];
            }
            $status = isset($closed[$j]) ? 'closed' : 'active';
            $jobs[] = [
                'id' => $jobId, 'company_id' => $companyIdx + 1, 'category_id' => $role[1] + 1, 'job_type_id' => self::int(1, count(self::JOB_TYPES)),
                'title' => $title, 'slug' => self::slug($title).'-'.str_pad(base_convert((string) ($jobId * 7919 + 100000), 10, 36), 6, '0', STR_PAD_LEFT),
                'description' => self::jobDescription($title, $companies[$companyIdx]['name'], $location, $skillNames),
                'location' => $location, 'salary_range' => self::chance(70) ? sprintf('$%d,000 - $%d,000', self::int(4, 12) * 10, self::int(13, 24) * 10) : null,
                'status' => $status, 'created_at' => $created, 'updated_at' => self::chance(30) ? $ts(self::int(0, $ago)) : $created,
            ];
            $jobCompany[$jobId] = $companyIdx + 1;
            $jobStatus[$jobId] = $status;
            $jobCreated[$jobId] = $created;
        }
        self::insert(new JobListing, $jobs);
        self::insert((new JobListing)->skills()->newPivot(), $jobSkills);
        unset($jobs, $jobSkills);

        // --- seeker skills
        $seekerSkills = [];
        $rowId = 0;
        for ($i = $seekerFirstId; $i <= $seekerLastId; $i++) {
            $count = self::int(0, 12);
            $picked = [];
            while (count($picked) < $count) {
                $picked[self::skewed($sizes['skills'])] = true;
            }
            foreach (array_keys($picked) as $k) {
                $seekerSkills[] = ['id' => ++$rowId, 'user_id' => $i, 'skill_id' => $k + 1, 'created_at' => $users[$i - 1]['created_at'], 'updated_at' => $users[$i - 1]['created_at']];
            }
        }
        self::insert((new User)->skills()->newPivot(), $seekerSkills);
        unset($seekerSkills);

        // --- applications (unique per job + user)
        $apps = [];
        $seen = [];
        $appsPerUser = [];
        $appsPerJob = [];
        while (count($apps) < $sizes['applications']) {
            $jobId = self::skewed($sizes['jobs']) + 1;
            $userId = $seekerFirstId + self::skewed($sizes['seekers']);
            $key = $jobId.':'.$userId;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $createdTs = strtotime($jobCreated[$jobId].' UTC') + self::int(600, 30 * $day);
            $createdTs = min($createdTs, $now - 60);
            $created = gmdate('Y-m-d H:i:s', $createdTs);
            $id = count($apps) + 1;
            $apps[] = [
                'id' => $id, 'job_id' => $jobId, 'user_id' => $userId,
                'resume_path' => 'resumes/'.substr(hash('sha256', "resume-{$id}"), 0, 40).'.pdf',
                'cover_letter' => self::chance(50) ? self::coverLetter() : null,
                'status' => self::weightedKey(self::STATUSES), 'created_at' => $created, 'updated_at' => $created,
            ];
            $appsPerUser[$userId] = ($appsPerUser[$userId] ?? 0) + 1;
            $appsPerJob[$jobId] = ($appsPerJob[$jobId] ?? 0) + 1;
        }
        self::insert(new Application, $apps);
        unset($apps, $seen);

        // --- who is heavy (derived from the data, so fixtures always match the rows)
        $jobsPerCompany = array_count_values($jobCompany);
        $heavyCompany = self::argmax($jobsPerCompany);
        $lightCompany = self::argmin($jobsPerCompany);
        $heavySeeker = self::argmax($appsPerUser);
        $lightSeeker = $seekerFirstId;
        foreach (range($seekerFirstId, $seekerLastId) as $id) {
            if (($appsPerUser[$id] ?? 0) < ($appsPerUser[$lightSeeker] ?? 0)) {
                $lightSeeker = $id;
            }
        }

        // --- conversations + messages
        $convs = [];
        $convPairs = [];
        $employerJobs = [];
        foreach ($jobCompany as $jobId => $companyId) {
            $employerJobs[$companyId][] = $jobId;
        }
        $remaining = $sizes['conversations'] - 1;
        $messageCounts = array_fill(0, $remaining, 1);
        for ($m = $sizes['messages'] - $sizes['hot_conversation_messages'] - $remaining; $m > 0; $m--) {
            $messageCounts[self::skewed($remaining)]++;
        }
        array_unshift($messageCounts, $sizes['hot_conversation_messages']);
        $messages = [];
        for ($c = 0; $c < $sizes['conversations']; $c++) {
            do {
                $employerId = $c === 0 ? $heavyCompany : self::skewed($sizes['employers']) + 1;
                $seekerId = $c === 0 ? $heavySeeker : $seekerFirstId + self::skewed($sizes['seekers']);
                $jobId = ($c === 0 || self::chance(70)) ? $employerJobs[$employerId][self::int(0, count($employerJobs[$employerId]) - 1)] : null;
                $pair = "{$employerId}:{$seekerId}:".($jobId ?? '-');
            } while (isset($convPairs[$pair]));
            $convPairs[$pair] = true;
            $count = $messageCounts[$c];
            // 500 minutes is the largest gap, so the whole thread fits before the frozen "now".
            $at = $now - ($count * 500 * 60 + self::int(5 * $day, 25 * $day));
            $first = null;
            for ($k = 0; $k < $count; $k++) {
                $at += self::int(60, 500 * 60);
                $first ??= $at;
                $sender = self::chance(55) ? $employerId : $seekerId;
                $readAt = self::chance(80) ? gmdate('Y-m-d H:i:s', min($at + self::int(30, 3600), $now)) : null;
                $messages[] = [
                    'id' => count($messages) + 1, 'conversation_id' => $c + 1, 'sender_id' => $sender, 'content' => self::chatMessage(),
                    'read_at' => $readAt, 'created_at' => gmdate('Y-m-d H:i:s', $at), 'updated_at' => gmdate('Y-m-d H:i:s', $at),
                ];
            }
            $convs[] = ['id' => $c + 1, 'employer_id' => $employerId, 'seeker_id' => $seekerId, 'job_listing_id' => $jobId, 'created_at' => gmdate('Y-m-d H:i:s', (int) $first), 'updated_at' => gmdate('Y-m-d H:i:s', $at)];
        }
        self::insert(new Conversation, $convs);
        self::insert(new Message, $messages);
        unset($messages);

        // --- resume alerts
        $alerts = [];
        $keywords = ['PHP AND Laravel', 'Vue.js OR React', 'Python NOT Django', 'DevOps AND Kubernetes', '"Tailwind CSS"', 'TypeScript AND Node.js', 'Docker -jQuery', 'SQL AND Tableau'];
        for ($a = 1; $a <= $sizes['resume_alerts']; $a++) {
            $employerId = $a <= 8 ? $heavyCompany : self::skewed($sizes['employers']) + 1;
            $kw = $keywords[($a - 1) % count($keywords)];
            $created = $ts(self::int($day, 120 * $day));
            $alerts[] = [
                'id' => $a, 'user_id' => $employerId, 'name' => "Alert {$a}: {$kw}", 'keywords' => $kw,
                'search_criteria' => json_encode(['search' => $kw, 'skills' => [($a % 10) + 1, ($a % 7) + 11]], JSON_THROW_ON_ERROR),
                'created_at' => $created, 'updated_at' => $created,
            ];
        }
        self::insert(new ResumeAlert, $alerts);

        // --- Sanctum tokens (plain text is derived from a fixed string; only its sha256 is stored)
        $tokens = [];
        $plain = [];
        $tokenableType = (new User)->getMorphClass();
        foreach (['employer' => $heavyCompany, 'seeker' => $heavySeeker, 'employer_light' => $lightCompany, 'seeker_light' => $lightSeeker] as $role => $userId) {
            $entropy = substr(hash('sha256', "perf-token-{$role}"), 0, 40);
            $plain[$role] = $entropy.hash('crc32b', $entropy);
            $tokens[] = [
                'id' => count($tokens) + 1, 'tokenable_type' => $tokenableType, 'tokenable_id' => $userId, 'name' => "perf-{$role}",
                'token' => hash('sha256', $plain[$role]), 'abilities' => '["*"]', 'last_used_at' => null, 'expires_at' => null,
                'created_at' => $ts(60), 'updated_at' => $ts(60),
            ];
        }
        self::insert(new PersonalAccessToken, $tokens);

        return [
            'heavy_company' => $heavyCompany, 'light_company' => $lightCompany, 'heavy_seeker' => $heavySeeker, 'light_seeker' => $lightSeeker,
            'plain_tokens' => $plain, 'token_ids' => ['employer' => 1, 'seeker' => 2, 'employer_light' => 3, 'seeker_light' => 4],
        ];
    }

    /**
     * Named fixtures for the endpoint manifest, all derived from the inserted rows.
     *
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    private static function buildContext(array $facts): array
    {
        $employerId = $facts['heavy_company'];
        $seekerId = $facts['heavy_seeker'];
        $users = User::query()->whereKey([$employerId, $seekerId, $facts['light_company'], $facts['light_seeker']])
            ->get(['id', 'name', 'email', 'role'])->keyBy('id');
        $employerUser = $users->get($employerId);
        $lightEmployerUser = $users->get($facts['light_company']);
        $seekerUser = $users->get($seekerId);
        $lightSeekerUser = $users->get($facts['light_seeker']);
        $company = $employerUser->company()->firstOrFail(['id', 'name', 'slug']);
        $lightCompany = $lightEmployerUser->company()->firstOrFail(['id', 'name', 'slug']);

        $tokens = [];
        foreach ($facts['token_ids'] as $role => $id) {
            $tokens[$role] = $id.'|'.$facts['plain_tokens'][$role];
        }

        $employer = $employerUser->getRawOriginal() + [
            'company' => $company->getRawOriginal(),
            'jobs' => $company->jobs()->count(),
            'applications' => $company->applications()->count(),
        ];
        $seeker = $seekerUser->getRawOriginal() + [
            'applications' => $seekerUser->applications()->count(),
            'applied_job_id' => (int) $seekerUser->applications()->orderBy('id')->value('job_id'),
            'skills' => $seekerUser->skills()->count(),
        ];
        $employerLight = $lightEmployerUser->getRawOriginal() + [
            'company' => $lightCompany->getRawOriginal(),
            'jobs' => $lightCompany->jobs()->count(),
        ];
        $seekerLight = $lightSeekerUser->getRawOriginal() + ['applications' => $lightSeekerUser->applications()->count()];

        // Ownership-sensitive fixtures: active jobs of the heavy employer, by application count / skill count.
        $owned = $company->jobs()->active()->select('id');
        $applicationLeaders = (clone $owned)->withCount('applications')->orderByDesc('applications_count')->orderBy('id')
            ->limit(2)->get();
        $deleteJob = $applicationLeaders->first()->id;
        $updateJob = $applicationLeaders->last()->id;
        $matchJob = (clone $owned)->withCount('skills')->orderByDesc('skills_count')->orderBy('id')->firstOrFail()->id;

        $hotJob = JobListing::query()->active()->has('applications')->select('id', 'slug')->withCount('applications')
            ->orderByDesc('applications_count')->orderBy('id')->firstOrFail();

        $applyJob = JobListing::query()->active()->whereDoesntHave('applications', static fn (Builder $applications) => $applications->whereBelongsTo($lightSeekerUser, 'user'))
            ->select('id')->withCount('applications')->orderByDesc('applications_count')->orderBy('id')->firstOrFail()->id;

        $hotConversation = Conversation::query()->has('messages')->select('id', 'employer_id', 'seeker_id')->withCount('messages')
            ->orderByDesc('messages_count')->orderBy('id')->firstOrFail();
        if ((int) $hotConversation->employer_id !== $employerId || (int) $hotConversation->seeker_id !== $seekerId) {
            throw new LogicException('The hot conversation must be between the heavy employer and the heavy seeker.');
        }

        $newConversationSeeker = User::query()->where('role', UserRole::Seeker)
            ->whereDoesntHave('seekerConversations', static fn (Builder $conversations) => $conversations->whereBelongsTo($employerUser, 'employer'))
            ->orderBy('id')->value('id');

        $alertId = $employerUser->resumeAlerts()->orderBy('id')->value('id');
        $active = self::activeJobs(...);
        $categoryId = Category::query()->select('id')->withCount(['jobs' => $active])->orderByDesc('jobs_count')->orderBy('id')->firstOrFail()->id;
        $typeId = JobType::query()->select('id')->withCount(['jobs' => $active])->orderByDesc('jobs_count')->orderBy('id')->firstOrFail()->id;
        $skillNames = ['PHP', 'Laravel', 'Vue.js', 'Docker', 'SQL', 'Git', 'Tailwind CSS', 'REST APIs'];
        $skillIds = Skill::query()->whereIn('name', $skillNames)->pluck('id', 'name');

        return [
            'tokens' => $tokens,
            'employer' => $employer,
            'seeker' => $seeker,
            'employer_light' => $employerLight,
            'seeker_light' => $seekerLight,
            'login' => ['email' => $seeker['email'], 'password' => self::PASSWORD],
            'job' => ['id' => $hotJob->id, 'slug' => $hotJob->slug, 'applications' => (int) $hotJob->applications_count],
            'owned_job' => ['update' => (int) $updateJob, 'delete' => (int) $deleteJob, 'matches' => (int) $matchJob],
            'apply_job_id' => (int) $applyJob,
            'conversation' => ['id' => $hotConversation->id, 'messages' => (int) $hotConversation->messages_count],
            'new_conversation' => ['seeker_id' => (int) $newConversationSeeker, 'job_listing_id' => (int) $updateJob],
            'alert_id' => (int) $alertId,
            'category_id' => (int) $categoryId,
            'job_type_id' => (int) $typeId,
            'skill_ids' => [
                'php' => (int) $skillIds->get('PHP'),
                'laravel' => (int) $skillIds->get('Laravel'),
                'profile' => array_map(static fn (string $name): int => (int) $skillIds->get($name), $skillNames),
            ],
            'search' => ['boolean' => 'PHP AND Laravel', 'word' => 'engineer', 'candidate' => 'Laravel'],
        ];
    }

    /** @param  Builder<JobListing>  $jobs */
    private static function activeJobs(Builder $jobs): void
    {
        $jobs->active();
    }

    /**
     * Whether the data still equals what build() inserted (every request is rolled back, so
     * it must). Compares row counts and the fingerprint of the invariant columns.
     *
     * @param  array<string, mixed>  $ctx  the array returned by build()
     */
    public static function unchangedSince(array $ctx): bool
    {
        return self::counts() === $ctx['counts'] && self::fingerprint() === $ctx['fingerprint'];
    }

    // ------------------------------------------------------------------ verification data

    /**
     * @return array<string, int>
     */
    private static function counts(): array
    {
        $out = [];
        foreach (self::fingerprintModels() as [$model]) {
            $out[$model->getTable()] = $model->newQuery()->count();
        }
        $tokens = new PersonalAccessToken;
        $out[$tokens->getTable()] = $tokens->newQuery()->count();
        $out['employers'] = User::query()->where('role', UserRole::Employer)->count();
        $out['seekers'] = User::query()->where('role', UserRole::Seeker)->count();
        $out['active_jobs'] = JobListing::query()->active()->count();
        $out['closed_jobs'] = JobListing::query()->where('status', JobStatus::Closed)->count();

        return $out;
    }

    /** @return list<array{Model, list<string>}> */
    private static function fingerprintModels(): array
    {
        return [
            [new User, ['id', 'name', 'email', 'role', 'created_at']],
            [new Company, ['id', 'user_id', 'name', 'slug', 'description', 'logo', 'website']],
            [new Category, ['id', 'name', 'slug']],
            [new JobType, ['id', 'name', 'slug']],
            [new Skill, ['id', 'name']],
            [new JobListing, ['id', 'company_id', 'category_id', 'job_type_id', 'title', 'slug', 'description', 'location', 'salary_range', 'status', 'created_at']],
            [(new JobListing)->skills()->newPivot(), ['id', 'job_listing_id', 'skill_id']],
            [(new User)->skills()->newPivot(), ['id', 'user_id', 'skill_id']],
            [new Application, ['id', 'job_id', 'user_id', 'resume_path', 'cover_letter', 'status', 'created_at']],
            [new Conversation, ['id', 'employer_id', 'seeker_id', 'job_listing_id', 'created_at', 'updated_at']],
            [new Message, ['id', 'conversation_id', 'sender_id', 'content', 'read_at', 'created_at']],
            [new ResumeAlert, ['id', 'user_id', 'name', 'keywords', 'search_criteria']],
        ];
    }

    /**
     * sha1 of the invariant columns of every table (new columns do not affect it).
     *
     * @return array<string, string>
     */
    private static function fingerprint(): array
    {
        $all = hash_init('sha1');
        $out = [];
        foreach (self::fingerprintModels() as [$model, $columns]) {
            $table = $model->getTable();
            $h = hash_init('sha1');
            foreach ($model->newQuery()->orderBy($model->getKeyName())->select($columns)->cursor() as $row) {
                hash_update($h, json_encode(array_values($row->getRawOriginal()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            }
            $out[$table] = hash_final($h);
            hash_update($all, $table.'='.$out[$table]."\n");
        }
        $out['all'] = hash_final($all);

        return $out;
    }

    // ------------------------------------------------------------------ insert helpers

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private static function insert(Model $model, array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $extra = self::requiredDefaults($model, array_keys($rows[0]));
        if ($extra !== []) {
            foreach ($rows as &$row) {
                $row += $extra;
            }
            unset($row);
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            $model->newQuery()->insert($chunk);
        }
    }

    /**
     * NOT NULL columns without a default that this script does not know about (columns a
     * refactor added) get a neutral type default, so the same dataset can be loaded.
     *
     * @param  list<string>  $given
     * @return array<string, mixed>
     */
    private static function requiredDefaults(Model $model, array $given): array
    {
        $extra = [];
        $table = $model->getTable();
        foreach (Schema::getColumns($table) as $column) {
            if (in_array($column['name'], $given, true) || $column['nullable'] || $column['default'] !== null || $column['auto_increment']) {
                continue;
            }
            $type = strtolower($column['type_name']);
            $value = match (true) {
                str_contains($type, 'int'), str_contains($type, 'bool'), str_contains($type, 'real'), str_contains($type, 'float'), str_contains($type, 'double'), str_contains($type, 'decimal'), str_contains($type, 'numeric') => 0,
                str_contains($type, 'date'), str_contains($type, 'time') => self::FIXED_NOW,
                str_contains($type, 'json') => '{}',
                default => '',
            };
            $extra[$column['name']] = $value;
            self::$autoFilled["{$table}.{$column['name']}"] = (string) $value;
        }

        return $extra;
    }

    // ------------------------------------------------------------------ random helpers

    private static function int(int $min, int $max): int
    {
        return self::$rng->getInt($min, $max);
    }

    private static function chance(int $percent): bool
    {
        return self::int(1, 100) <= $percent;
    }

    private static function pick(array $list): mixed
    {
        return $list[self::int(0, count($list) - 1)];
    }

    /**
     * Index in [0, n): half the draws are uniform, half are squared (heavily biased to 0),
     * which yields a few very busy employers / jobs / seekers. Integer maths only, so the
     * result is identical on every platform.
     */
    private static function skewed(int $n): int
    {
        if (self::int(0, 1) === 0) {
            return self::int(0, $n - 1);
        }
        $u = self::int(0, 9999);

        return min($n - 1, intdiv($n * $u * $u, 100_000_000));
    }

    /**
     * @param  list<int>  $weights
     */
    private static function weighted(array $weights): int
    {
        $roll = self::int(1, array_sum($weights));
        foreach ($weights as $i => $w) {
            if (($roll -= $w) <= 0) {
                return $i;
            }
        }

        return count($weights) - 1;
    }

    /**
     * @param  array<string, int>  $weights
     */
    private static function weightedKey(array $weights): string
    {
        return array_keys($weights)[self::weighted(array_values($weights))];
    }

    /**
     * @param  array<int, int>  $counts
     */
    private static function argmax(array $counts): int
    {
        $best = null;
        foreach ($counts as $id => $n) {
            if ($best === null || $n > $counts[$best] || ($n === $counts[$best] && $id < $best)) {
                $best = $id;
            }
        }

        return (int) $best;
    }

    /**
     * @param  array<int, int>  $counts
     */
    private static function argmin(array $counts): int
    {
        $best = null;
        foreach ($counts as $id => $n) {
            if ($best === null || $n < $counts[$best] || ($n === $counts[$best] && $id < $best)) {
                $best = $id;
            }
        }

        return (int) $best;
    }

    private static function slug(string $text): string
    {
        $slug = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $text));

        return trim($slug, '-');
    }

    private static function personName(int $i, string $kind): string
    {
        return self::FIRST_NAMES[$i % 30].' '.self::LAST_NAMES[(intdiv($i, 30) + $i * 7 + ($kind === 'E' ? 3 : 0)) % 30];
    }

    // ------------------------------------------------------------------ text helpers

    /**
     * @param  list<string>  $skills
     */
    private static function jobDescription(string $title, string $company, string $location, array $skills): string
    {
        $s = static fn (int $i): string => $skills[$i % max(1, count($skills))] ?? 'modern tooling';
        $intro = [
            "{$company} is looking for a {$title} to join our team in {$location}.",
            "We are growing and need a {$title} ({$location}) who enjoys shipping work that customers notice.",
            "Join {$company} as a {$title}. You will work with a small, friendly team based in {$location}.",
            "As our next {$title} at {$company} you will own meaningful projects from the first idea to production.",
        ];
        $duties = [
            'Design, build and maintain features that are used by thousands of people every day.',
            'Review pull requests, write clear documentation and help teammates unblock themselves.',
            'Work closely with product, design and support to understand the problem before writing code.',
            'Improve performance, reliability and the developer experience of our core platform.',
            'Take part in planning, estimation and retrospectives and help us keep the process light.',
            'Investigate production issues, find root causes and make sure they do not come back.',
            'Mentor colleagues and share what you learn in short internal talks and write-ups.',
            'Break down ambiguous goals into small, shippable steps and communicate progress openly.',
        ];
        $needs = [
            'You have solid, hands-on experience with %s and %s, and you are comfortable learning new tools.',
            'Practical knowledge of %s is essential; experience with %s is a strong plus.',
            'We expect good working knowledge of %s, %s and the habits that keep projects maintainable.',
        ];
        $perks = [
            'We offer flexible hours, a learning budget, 25 days of paid leave and a modern home-office setup.',
            'Benefits include private health insurance, a yearly team retreat and a transparent salary band.',
            'You get a laptop of your choice, paid conference travel and time to contribute to open source.',
            'We run a four-day work week in summer and care about sustainable pace more than heroics.',
        ];
        $parts = [self::pick($intro)];
        for ($i = self::int(2, 4); $i > 0; $i--) {
            $parts[] = self::pick($duties);
        }
        $parts[] = sprintf(self::pick($needs), $s(0), $s(1));
        if (count($skills) > 2) {
            $parts[] = 'Nice to have: '.implode(', ', array_slice($skills, 2)).'.';
        }
        $parts[] = self::pick($perks);
        $parts[] = 'Apply with your resume and a short note about a project you are proud of.';

        return implode("\n\n", $parts);
    }

    private static function coverLetter(): string
    {
        $open = ['Dear hiring team,', 'Hello,', 'Hi there,', 'Good morning,'];
        $body = [
            'I have followed your company for a while and your product direction really resonates with me.',
            'My background matches the role well and I am excited about the chance to contribute from day one.',
            'In my current job I lead a small team and I enjoy turning vague requirements into reliable software.',
            'I would welcome a short call to talk about how I can help with your roadmap this year.',
            'Please find my resume attached; I am happy to share code samples or references on request.',
        ];
        $text = self::pick($open);
        for ($i = self::int(2, 4); $i > 0; $i--) {
            $text .= ' '.self::pick($body);
        }

        return $text.' Kind regards.';
    }

    private static function chatMessage(): string
    {
        $parts = [
            'Thanks for applying, we liked your resume.', 'Are you available for a call this week?', 'Could you share a bit more about your recent projects?',
            'Sure, tomorrow afternoon works well for me.', 'I can start in about a month.', 'Let me check with the team and get back to you.',
            'Great, I will send a calendar invite shortly.', 'What are your salary expectations for this role?', 'I am flexible, depending on the full package.',
            'Please confirm the time zone you are working in.', 'Looking forward to speaking with you.', 'Do you have any questions about the team or the stack?',
            'Yes, how does the on-call rotation work?', 'The next step is a short technical conversation with two engineers.',
        ];
        $text = self::pick($parts);
        for ($i = self::int(0, 2); $i > 0; $i--) {
            $text .= ' '.self::pick($parts);
        }

        return $text;
    }
}
