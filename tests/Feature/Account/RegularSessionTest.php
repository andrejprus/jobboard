<?php

namespace Tests\Feature\Account;

use App\Models\Users\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class RegularSessionTest extends TestCase
{
    private const ORIGIN = 'https://jobboard.prus.dev';

    private const RETIRED_COOKIES = ['jobboard_demo' => '1', 'jobboard_preview_session' => 'obsolete'];

    private string $site;

    private string $key;

    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = realpath(sys_get_temp_dir()).'/jobboard-session-'.bin2hex(random_bytes(12));
        $this->key = 'base64:'.base64_encode(random_bytes(32));
        foreach (['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $path) {
            mkdir($this->site.'/storage/'.$path, 0700, true);
        }
        touch($this->site.'/database.sqlite');
        foreach (['admin', 'candidate', 'employer'] as $role) {
            $this->accounts[$role] = ['email' => $role.'@site.invalid', 'password' => Str::random(25)];
        }
        $this->runWorker(['create' => $this->accounts]);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->site);
        parent::tearDown();
    }

    public function test_public_pages_expose_no_accounts_and_retired_cookies_never_grant_a_role(): void
    {
        foreach ([[], self::RETIRED_COOKIES, ['jobboard_demo' => 'invalid']] as $cookies) {
            $page = $this->request('/login', cookies: $cookies);
            self::assertSame(200, $page['status']);
            self::assertFalse($page['credentials']);
            self::assertSame(401, $this->request('/api/v1/auth/me', cookies: $cookies)['status']);
            self::assertSame(401, $this->request('/api/v1/admin/dashboard', cookies: $cookies)['status']);
        }

        $csrf = $this->request('/sanctum/csrf-cookie', cookies: self::RETIRED_COOKIES);
        $cookies = $csrf['cookies'] + self::RETIRED_COOKIES;
        $retired = ['email' => 'admin@preview.invalid', 'password' => Str::random(20)];
        self::assertSame(422, $this->request('/api/v1/auth/login', 'POST', $cookies, $retired)['status']);
        self::assertSame(401, $this->request('/api/user', cookies: $cookies)['status']);
    }

    public function test_login_autofill_is_limited_to_the_allowed_network_and_is_never_publicly_cached(): void
    {
        $endpoint = '/api/v1/auth/sign-in-options';
        $this->assertSame([], $this->request($endpoint)['cards']);
        $this->runWorker(['enable' => $this->accounts]);
        $this->assertFalse($this->request('/login')['credentials']);
        $options = $this->request($endpoint);
        self::assertSame(200, $options['status']);
        self::assertSame(['admin', 'candidate', 'employer'], $options['cards']);
        self::assertTrue($options['no_store']);
        self::assertTrue($this->request('/robots.txt')['disallowed']);
        self::assertSame(401, $this->request('/api/v1/admin/dashboard')['status']);
        $outside = ['REMOTE_ADDR' => '192.0.2.74'];
        foreach ([
            $outside,
            $outside + ['HTTP_X_FORWARDED_FOR' => '127.0.0.1'],
            ['HTTP_FORWARDED' => 'for=127.0.0.1'],
            ['HTTP_SEC_FETCH_SITE' => 'cross-site'],
            ['HTTP_ORIGIN' => 'https://other.invalid'],
        ] as $server) {
            $result = $this->request($endpoint, server: $server);
            self::assertFalse($result['credentials']);
            self::assertSame([], $result['cards']);
        }

        $cookies = $this->request('/sanctum/csrf-cookie')['cookies'];
        self::assertSame(422, $this->request('/api/v1/auth/login', 'POST', $cookies, $this->accounts['admin'], $outside)['status']);
        self::assertSame(200, $this->request('/api/v1/auth/login', 'POST', $cookies, $this->accounts['admin'])['status']);
    }

    public function test_publication_replaces_only_the_paired_network_and_preserves_normal_authentication(): void
    {
        $endpoint = '/api/v1/auth/sign-in-options';
        $this->runWorker(['enable' => $this->accounts]);
        $network = ['REMOTE_ADDR' => '93.184.216.34'];
        $publish = ['publish' => $network, 'apply' => true];
        foreach ([
            ['publish' => ['REMOTE_ADDR' => '127.0.0.1']],
            ['publish' => $network + ['HTTP_X_FORWARDED_FOR' => '127.0.0.1']],
            ['publish' => $network + ['HTTP_FORWARDED' => 'for=127.0.0.1']],
            ['publish' => $network + ['HTTP_HOST' => 'other.invalid']],
            ['publish' => $network + ['HTTPS' => 'off']],
            ['unpaired' => true],
        ] as $invalid) {
            self::assertFalse($this->runWorker($invalid + $publish)['complete']);
        }
        self::assertSame(['complete' => true, 'network_matches' => false], $this->runWorker(['apply' => false] + $publish));
        self::assertSame([], $this->request($endpoint, server: $network)['cards']);
        self::assertCount(3, $this->request($endpoint)['cards']);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            self::assertSame(['complete' => true, 'network_matches' => true], $this->runWorker($publish));
            self::assertSame([], $this->request($endpoint)['cards']);
            self::assertSame(['admin', 'candidate', 'employer'], $this->request($endpoint, server: $network)['cards']);
            self::assertSame(0600, fileperms($this->site.'/storage/framework/sign-in-options.enc') & 0777);
        }
        $cookies = $this->request('/sanctum/csrf-cookie', server: $network)['cookies'];
        self::assertSame(422, $this->request('/api/v1/auth/login', 'POST', $cookies, $this->accounts['admin'])['status']);
        self::assertSame(200, $this->request('/api/v1/auth/login', 'POST', $cookies, $this->accounts['admin'], $network)['status']);
    }

    public function test_publication_rejects_mismatched_cabinets_and_passwords(): void
    {
        foreach (['role', 'password'] as $fault) {
            $accounts = $this->accounts;
            if ($fault === 'role') {
                $accounts['candidate'] = $accounts['employer'];
            } else {
                $accounts['candidate']['password'] = Str::random(25);
            }
            $this->runWorker(['enable' => $accounts]);
            $result = $this->runWorker(['publish' => ['REMOTE_ADDR' => '93.184.216.34'], 'apply' => true]);
            self::assertSame('Sign-in account mismatch', $result['issue']);
            self::assertCount(3, $this->request('/api/v1/auth/sign-in-options')['cards']);
        }
    }

    public function test_roles_share_the_standard_sign_in_and_persist_edits_across_http_workers(): void
    {
        foreach ($this->accounts as $role => $account) {
            $csrf = $this->request('/sanctum/csrf-cookie', cookies: self::RETIRED_COOKIES);
            self::assertSame(204, $csrf['status']);
            $login = $this->request('/api/v1/auth/login', 'POST', $csrf['cookies'] + self::RETIRED_COOKIES, $account);
            self::assertSame(200, $login['status']);
            self::assertFalse($login['token']);
            self::assertArrayHasKey('fixture_site', $login['cookies']);
            self::assertArrayHasKey('XSRF-TOKEN', $login['cookies']);
            $cookies = $login['cookies'];
            $marked = $cookies + self::RETIRED_COOKIES;
            $user = $this->request('/api/v1/auth/me', cookies: $marked);
            self::assertSame(200, $user['status']);
            self::assertSame('en', $user['locale']);
            self::assertSame($role, $user['cabinet']);
            self::assertSame($account['email'], $user['email']);
            self::assertSame($role === 'admin' ? 200 : 403, $this->request('/api/v1/admin/dashboard', cookies: $marked)['status']);

            $language = '/api/v1/auth/preferences/language';
            $input = ['preferred_locale' => 'de'];
            self::assertSame(419, $this->request($language, 'PATCH', ['XSRF-TOKEN' => 'stale'] + $marked, $input)['status']);
            self::assertSame(204, $this->request($language, 'PATCH', $marked, $input)['status']);
            $saved = $this->request('/api/v1/auth/me', cookies: $cookies);
            self::assertSame($account['email'], $saved['email']);
            self::assertSame('de', $saved['locale']);
            self::assertSame(200, $this->request('/api/v1/auth/logout', 'POST', $marked)['status']);
            self::assertSame(401, $this->request('/api/v1/auth/me', cookies: $cookies)['status']);
        }
    }

    private function request(string $path, string $method = 'GET', array $cookies = [], array $input = [], array $server = []): array
    {
        $result = $this->runWorker(compact('path', 'method', 'cookies', 'input', 'server'));
        self::assertArrayNotHasKey('jobboard_preview_session', $result['cookies']);
        self::assertArrayNotHasKey('jobboard_demo', $result['cookies']);

        return $result;
    }

    private function runWorker(array $payload): array
    {
        $root = $this->site;
        $process = new Process([PHP_BINARY, '-r', 'require "vendor/autoload.php"; Tests\Feature\Account\RegularSessionTest::worker();'], dirname(__DIR__, 3), [
            'APP_ENV' => isset($payload['create']) ? 'testing' : 'production', 'APP_DEBUG' => 'false', 'APP_KEY' => $this->key, 'APP_URL' => self::ORIGIN,
            'APP_CONFIG_CACHE' => $root.'/config.php', 'APP_ROUTES_CACHE' => $root.'/routes.php', 'APP_SERVICES_CACHE' => $root.'/services.php',
            'APP_PACKAGES_CACHE' => $root.'/packages.php', 'APP_EVENTS_CACHE' => $root.'/events.php',
            'LARAVEL_STORAGE_PATH' => $root.'/storage', 'VIEW_COMPILED_PATH' => $root.'/storage/framework/views',
            'DB_CONNECTION' => 'sqlite', 'DB_URL' => '', 'DB_DATABASE' => $root.'/database.sqlite',
            'SANCTUM_STATEFUL_DOMAINS' => 'jobboard.prus.dev', 'SESSION_DRIVER' => 'file', 'SESSION_COOKIE' => 'fixture_site',
            'BCRYPT_ROUNDS' => '4', 'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'null',
        ]);
        $process->setInput(json_encode($payload, JSON_THROW_ON_ERROR))->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    // Boot a new kernel for each request so neither authentication nor edits can survive only in memory.
    public static function worker(): void
    {
        $payload = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        $app = require 'bootstrap/app.php';
        $app->useEnvironmentPath(dirname(getenv('DB_DATABASE')));
        if (isset($payload['publish'])) {
            $app->make(ConsoleKernel::class)->bootstrap();
            self::assertSame(getenv('LARAVEL_STORAGE_PATH'), storage_path());
            require 'tools/deployment/sign-in-publication.php';
            $address = decrypt(file_get_contents(storage_path('framework/sign-in-options.enc')), false);
            $previous = json_decode($address, true, flags: JSON_THROW_ON_ERROR)['addresses'][0];
            $key = Str::random(64);
            $proof = publicationProof(isset($payload['unpaired']) ? Str::random(64) : $key, $previous);
            try {
                $result = publishSignInNetwork(['proof' => $proof, 'apply' => $payload['apply']], $key,
                    $payload['publish'] + ['HTTPS' => 'on', 'HTTP_HOST' => 'jobboard.prus.dev']);
            } catch (\RuntimeException $error) {
                $result = ['complete' => false, 'issue' => $error->getMessage()];
            }
            echo json_encode($result, JSON_THROW_ON_ERROR);

            return;
        }
        if (isset($payload['enable'])) {
            $app->make(ConsoleKernel::class)->bootstrap();
            self::assertSame(getenv('LARAVEL_STORAGE_PATH'), storage_path());
            file_put_contents(storage_path('framework/sign-in-options.enc'), app('encrypter')->encryptString(json_encode([
                'accounts' => $payload['enable'], 'origin' => self::ORIGIN, 'addresses' => ['127.0.0.1'],
            ], JSON_THROW_ON_ERROR)));
            echo '{}';

            return;
        }

        if (isset($payload['create'])) {
            $console = $app->make(ConsoleKernel::class);
            $console->bootstrap();
            self::assertTrue($app->environment('testing'));
            self::assertSame(0, $console->call('migrate', ['--no-interaction' => true]));
            foreach ($payload['create'] as $role => $credentials) {
                $factory = match ($role) {
                    'admin' => User::factory()->admin(),
                    'employer' => User::factory()->employer(),
                    'candidate' => User::factory()->seeker(),
                    default => self::fail('Unknown account type for the session fixture.'),
                };
                $factory->create($credentials + ['preferred_locale' => 'en']);
            }
            echo '{}';

            return;
        }

        $app->instance(Vite::class, new class extends Vite
        {
            public function __invoke($entrypoints, $buildDirectory = null)
            {
                return new HtmlString('');
            }
        });
        $kernel = $app->make(Kernel::class);
        $request = Request::create(self::ORIGIN.$payload['path'], $payload['method'], $payload['input'], $payload['cookies'], [], $payload['server'] + [
            'HTTP_ACCEPT' => str_starts_with($payload['path'], '/api/') ? 'application/json' : 'text/html',
            'HTTP_ORIGIN' => self::ORIGIN, 'HTTP_REFERER' => self::ORIGIN.'/login',
            'HTTP_X_XSRF_TOKEN' => $payload['cookies']['XSRF-TOKEN'] ?? '',
        ]);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        self::assertTrue($app->isProduction());
        self::assertSame(getenv('DB_DATABASE'), config('database.connections.sqlite.database'));
        self::assertSame(getenv('LARAVEL_STORAGE_PATH'), storage_path());
        $content = (string) $response->getContent();
        $data = json_decode($content, true);
        $cookies = [];
        foreach ($response->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie->getValue();
        }
        echo json_encode([
            'status' => $response->getStatusCode(), 'cookies' => $cookies, 'token' => isset($data['token']) || isset($data['data']['token']),
            'email' => $data['data']['email'] ?? null, 'cabinet' => $data['data']['cabinet'] ?? null, 'locale' => $data['data']['preferred_locale'] ?? null,
            'cards' => array_column((array) ($data['data'] ?? []), 'cabinet'),
            'no_store' => $response->headers->hasCacheControlDirective('private') && $response->headers->hasCacheControlDirective('no-store'),
            'disallowed' => str_contains($content, "Disallow: /\n"),
            'credentials' => Str::contains($content, ['development-sign-in', 'preview-sign-in', '@preview.invalid', '@site.invalid', 'admin@example.com', getenv('APP_KEY')]),
        ], JSON_THROW_ON_ERROR);
    }
}
