<?php

namespace Tests\Feature\Account;

use App\Models\Security\SecurityEvent;
use App\Models\SystemHealth\ApiRequestMetric;
use App\Models\Users\DatabaseSession;
use App\Models\Users\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class HostedPreviewTest extends TestCase
{
    private const ORIGIN = 'https://jobboard.prus.dev';

    private string $site;

    private string $preview;

    private string $key;

    private array $ordinary;

    private array $manifest;

    private bool $transient = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = realpath(sys_get_temp_dir()).'/jobboard-preview-'.bin2hex(random_bytes(12));
        $this->preview = $this->site.'/storage/framework/jobboard-preview';
        $this->key = 'base64:'.base64_encode(random_bytes(32));
        $this->ordinary = ['email' => 'ordinary@site.invalid', 'password' => Str::random(25)];
        $this->manifest = ['version' => 1, 'host' => 'jobboard.prus.dev', 'generation' => bin2hex(random_bytes(16))];
        foreach (['admin', 'candidate', 'employer'] as $role) {
            $this->manifest['accounts'][$role] = ['email' => $role.'@preview.invalid', 'password' => Str::random(20)];
        }

        foreach ([$this->site, $this->preview] as $root) {
            foreach (['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $path) {
                mkdir($root.'/storage/'.$path, 0700, true);
            }
            touch($root.'/database.sqlite');
            $accounts = $root === $this->site ? ['ordinary' => $this->ordinary] : $this->manifest['accounts'];
            $this->runWorker(['create' => $accounts], 'testing', $root);
        }
        $this->publish();
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->site);
        parent::tearDown();
    }

    public function test_only_verified_synthetic_accounts_are_visible_on_the_configured_https_site(): void
    {
        $this->manifest['accounts']['admin']['private'] = $this->ordinary['password'];
        $this->publish();
        foreach (['/login', '/'] as $page) {
            $response = $this->request($page);
            self::assertSame(200, $response['status']);
            self::assertSame(['admin', 'candidate', 'employer'], array_keys($response['preview']));
            self::assertSame(['email', 'password'], array_keys($response['preview']['admin']));
            self::assertFalse($response['development']);
            self::assertFalse($response['leaked']);
        }

        foreach (['https://other.invalid', 'http://jobboard.prus.dev'] as $origin) {
            self::assertNull($this->request('/login', origin: $origin)['preview']);
            self::assertSame(503, $this->request('/login', cookies: ['jobboard_demo' => '1'], origin: $origin)['status']);
        }
        foreach (['local', 'testing'] as $environment) {
            $response = $this->request('/login', cookies: ['jobboard_demo' => '1'], environment: $environment);
            self::assertTrue($response['development']);
            self::assertNull($response['preview']);
        }

        $this->manifest['accounts']['admin']['email'] = $this->ordinary['email'];
        $this->publish();
        self::assertNull($this->request('/login')['preview']);
        $this->manifest['accounts']['admin']['email'] = 'admin@preview.invalid';
        $this->publish();
        chmod($this->preview.'/ready.json', 0644);
        self::assertNull($this->request('/login')['preview']);
        chmod($this->preview.'/ready.json', 0600);
        file_put_contents($this->preview.'/ready.json', '{');
        self::assertNull($this->request('/login')['preview']);
        $this->publish();
        $this->runWorker(['create' => ['ordinary' => $this->ordinary]], 'testing', $this->preview);
        self::assertNull($this->request('/login')['preview']);
        self::assertSame(503, $this->request('/sanctum/csrf-cookie', cookies: ['jobboard_demo' => '1'])['status']);
        unlink($this->preview.'/database.sqlite');
        symlink($this->site.'/database.sqlite', $this->preview.'/database.sqlite');
        self::assertNull($this->request('/login')['preview']);
        self::assertSame(503, $this->request('/api/user', cookies: ['jobboard_demo' => '1'])['status']);
    }

    public function test_fresh_http_workers_authenticate_each_role_without_changes_or_shared_sessions(): void
    {
        $ordinary = $this->signIn($this->ordinary, []);
        self::assertSame('ordinary@site.invalid', $this->request('/api/user', cookies: $ordinary)['email']);
        $marker = ['jobboard_demo' => '1'];
        self::assertSame(401, $this->request('/api/user', cookies: $marker + $ordinary)['status']);
        self::assertSame(403, $this->request('/api/v1/auth/login', 'POST', $marker, $this->ordinary)['status']);
        $accounts = $this->request('/login')['preview'];
        self::assertSame(419, $this->request('/api/v1/auth/login', 'POST', $marker + $ordinary, $accounts['admin'])['status']);
        self::assertSame(403, $this->request('/api/user', cookies: $marker, headers: ['HTTP_AUTHORIZATION' => 'Bearer fixture'])['status']);
        self::assertSame(403, $this->request('/api/v1/auth/register/candidate', 'POST', $marker)['status']);
        self::assertSame(403, $this->request('/api/v1/auth/forgot-password', 'POST', $marker)['status']);
        self::assertSame(403, $this->request('/api/v1/auth/sessions', 'DELETE', $marker)['status']);
        self::assertSame(403, $this->request('/api/v1/auth/sessions', 'POST', $marker, headers: ['HTTP_X_HTTP_METHOD_OVERRIDE' => 'DELETE'])['status']);

        foreach ($accounts as $role => $account) {
            $cookies = $this->signIn($account, $marker + $ordinary);
            self::assertSame($ordinary['fixture_site'], $cookies['fixture_site']);
            self::assertArrayHasKey('jobboard_preview_session', $cookies);
            $user = $this->request('/api/user', cookies: $cookies);
            self::assertSame(200, $user['status']);
            self::assertSame($role, $user['cabinet']);
            self::assertSame($account['email'], $user['email']);
            self::assertTrue($user['isolated']);
            self::assertTrue($user['clean']);
            self::assertFalse($user['leaked']);
            self::assertSame(401, $this->request('/api/user', cookies: ['fixture_site' => $cookies['jobboard_preview_session']])['status']);
            self::assertSame(403, $this->request('/api/v1/auth/tokens', 'POST', $cookies, $account)['status']);
            self::assertSame(403, $this->request('/api/login', 'POST', $cookies, $account)['status']);
            self::assertSame(403, $this->request('/api/v1/auth/preferences/language', 'PATCH', $cookies, ['language' => 'en'])['status']);
            if ($role === 'admin') {
                self::assertSame(200, $this->request('/api/v1/admin/dashboard', cookies: $cookies)['status']);
                self::assertSame($accounts, $this->request('/admin', cookies: $cookies)['preview']);
                foreach (['admin/monitoring', 'admin/security', 'admin/audit-log', 'admin/backup', 'admin/system-data', 'admin/seo/indexing', 'auth/tokens', 'auth/sessions', 'account/sessions', 'auth/two-factor'] as $path) {
                    self::assertSame(403, $this->request('/api/v1/'.$path, cookies: $cookies)['status'], $path);
                }
            }
            $logout = $this->request('/api/v1/auth/logout', 'POST', $cookies);
            self::assertSame(200, $logout['status']);
            self::assertSame(401, $this->request('/api/user', cookies: $cookies)['status']);
            self::assertSame('ordinary@site.invalid', $this->request('/api/user', cookies: $ordinary)['email']);
        }

        $cookies = $this->signIn($accounts['candidate'], $marker);
        $this->manifest['generation'] = bin2hex(random_bytes(16));
        $this->publish();
        self::assertSame(401, $this->request('/api/user', cookies: $cookies)['status']);
        unlink($this->preview.'/ready.json');
        self::assertNull($this->request('/login')['preview']);
        $missing = $this->request('/api/user', cookies: $marker + $ordinary);
        self::assertSame(503, $missing['status']);
        self::assertArrayNotHasKey('fixture_site', $missing['cookies']);
        self::assertArrayNotHasKey('jobboard_demo', $missing['cookies']);
        self::assertNull($missing['email']);
    }

    public function test_preview_for_shared_database_never_uses_the_site_connection_or_a_database_file(): void
    {
        $this->transient = true;
        $marker = ['jobboard_demo' => '1'];
        $response = $this->request('/login', cookies: $marker);
        self::assertSame(200, $response['status']);
        self::assertTrue($response['isolated']);
        self::assertFalse($response['leaked']);
        self::assertSame(['admin', 'candidate', 'employer'], array_keys($response['preview']));
        foreach ($response['preview'] as $role => $account) {
            $cookies = $this->signIn($account, $marker);
            $user = $this->request('/api/user', cookies: $cookies);
            self::assertSame($role, $user['cabinet']);
            self::assertTrue($user['isolated']);
            self::assertTrue($user['clean']);
            self::assertSame(403, $this->request('/api/v1/auth/tokens', 'POST', $cookies, $account)['status']);
            self::assertSame(200, $this->request('/api/v1/auth/logout', 'POST', $cookies)['status']);
        }
        self::assertSame(503, $this->request('/api/user', cookies: $marker, origin: 'https://other.invalid')['status']);
        self::assertFileDoesNotExist($this->site.'/storage/framework/jobboard-roles/database.sqlite');
    }

    private function publish(): void
    {
        file_put_contents($this->preview.'/ready.json', json_encode($this->manifest, JSON_THROW_ON_ERROR));
        chmod($this->preview.'/ready.json', 0600);
    }

    private function signIn(array $credentials, array $cookies): array
    {
        $csrf = $this->request('/sanctum/csrf-cookie', cookies: $cookies);
        self::assertSame(204, $csrf['status']);
        self::assertArrayHasKey('XSRF-TOKEN', $csrf['cookies']);
        $cookies = $csrf['cookies'] + $cookies;
        $login = $this->request('/api/v1/auth/login', 'POST', $cookies, $credentials);
        self::assertSame(200, $login['status']);
        self::assertFalse($login['token']);

        return $login['cookies'] + $cookies;
    }

    private function request(string $path, string $method = 'GET', array $cookies = [], array $input = [], string $origin = self::ORIGIN, string $environment = 'production', array $headers = []): array
    {
        return $this->runWorker(compact('path', 'method', 'cookies', 'input', 'origin', 'headers') + ['ordinary' => $this->ordinary], $environment, $this->site);
    }

    private function runWorker(array $payload, string $environment, string $root): array
    {
        $process = new Process([PHP_BINARY, '-r', 'require "vendor/autoload.php"; Tests\Feature\Account\HostedPreviewTest::worker();'], dirname(__DIR__, 3), [
            'APP_ENV' => $environment, 'APP_DEBUG' => 'false', 'APP_KEY' => $this->key, 'APP_URL' => self::ORIGIN.'/',
            'APP_CONFIG_CACHE' => $root.'/config.php', 'APP_ROUTES_CACHE' => $root.'/routes.php', 'APP_SERVICES_CACHE' => $root.'/services.php',
            'APP_PACKAGES_CACHE' => $root.'/packages.php', 'APP_EVENTS_CACHE' => $root.'/events.php',
            'LARAVEL_STORAGE_PATH' => $root.'/storage', 'VIEW_COMPILED_PATH' => $root.'/storage/framework/views',
            'DB_CONNECTION' => $this->transient ? 'mariadb' : 'sqlite', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1',
            'DB_USERNAME' => 'fixture', 'DB_PASSWORD' => '', 'DB_URL' => '', 'DB_DATABASE' => $root.'/database.sqlite',
            'SANCTUM_STATEFUL_DOMAINS' => 'jobboard.prus.dev', 'SESSION_DRIVER' => 'file', 'SESSION_COOKIE' => 'fixture_site',
            'BCRYPT_ROUNDS' => '4', 'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'null',
        ]);
        $process->setInput(json_encode($payload, JSON_THROW_ON_ERROR))->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    // A real kernel per request exercises the pre-provider boundary and encrypted file session.
    public static function worker(): void
    {
        $payload = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        $app = require 'bootstrap/app.php';
        $app->useEnvironmentPath(dirname(getenv('DB_DATABASE')));
        if (isset($payload['create'])) {
            $console = $app->make(ConsoleKernel::class);
            $console->bootstrap();
            self::assertTrue($app->environment('testing'));
            self::assertSame(0, $console->call('migrate', ['--no-interaction' => true]));
            foreach ($payload['create'] as $role => $credentials) {
                $factory = match ($role) {
                    'admin' => User::factory()->admin(),
                    'employer' => User::factory()->employer(),
                    default => User::factory()->seeker(),
                };
                $factory->create($credentials + ['is_demo' => $role !== 'ordinary']);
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
        $request = Request::create($payload['origin'].$payload['path'], $payload['method'], $payload['input'], $payload['cookies'], [], $payload['headers'] + [
            'HTTP_ACCEPT' => str_starts_with($payload['path'], '/api/') ? 'application/json' : 'text/html',
            'HTTP_ORIGIN' => $payload['origin'], 'HTTP_REFERER' => $payload['origin'].'/login',
            'HTTP_X_XSRF_TOKEN' => $payload['cookies']['XSRF-TOKEN'] ?? '',
        ]);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        $content = (string) $response->getContent();
        $user = json_decode($content, true);
        $cookies = [];
        foreach ($response->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie->getValue();
        }
        preg_match('/<script id="preview-sign-in" type="application\/json">(.*?)<\/script>/', $content, $matches);
        $transient = getenv('DB_CONNECTION') === 'mariadb';
        $preview = dirname(getenv('DB_DATABASE')).'/storage/framework/'.($transient ? 'jobboard-roles' : 'jobboard-preview');
        $isolated = config('database.connections.sqlite.database') === ($transient ? ':memory:' : $preview.'/database.sqlite')
            && config('database.default') === 'sqlite' && storage_path() === $preview.'/storage';
        echo json_encode([
            'status' => $response->getStatusCode(), 'cookies' => $cookies, 'token' => isset($user['token']),
            'email' => $user['email'] ?? null, 'cabinet' => $user['cabinet'] ?? null,
            'development' => str_contains($content, 'development-sign-in'),
            'preview' => isset($matches[1]) ? json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR) : null,
            'leaked' => str_contains($content, getenv('APP_KEY')) || str_contains($content, $payload['ordinary']['password'])
                || str_contains($content, $payload['ordinary']['email']) || str_contains($content, 'admin@example.com'),
            'isolated' => $isolated && array_keys(config('database.connections')) === ['sqlite'] && config('app.key') !== getenv('APP_KEY')
                && config('app.previous_keys') === [] && storage_path() === $preview.'/storage'
                && config('filesystems.disks.local.root') === $preview.'/storage/app/private'
                && config('session.driver') === 'file' && config('session.encrypt') && config('cache.default') === 'file'
                && config('mail.default') === 'array' && config('queue.default') === 'null' && Http::preventingStrayRequests()
                && $response->headers->hasCacheControlDirective('no-store') && $response->headers->get('X-Robots-Tag') === 'noindex, nofollow',
            'clean' => $isolated && $response->isSuccessful() && User::query()->whereNotNull('last_login_at')->doesntExist()
                && SecurityEvent::query()->doesntExist() && ApiRequestMetric::query()->doesntExist()
                && DatabaseSession::query()->doesntExist() && PersonalAccessToken::query()->doesntExist(),
        ], JSON_THROW_ON_ERROR);
    }
}
