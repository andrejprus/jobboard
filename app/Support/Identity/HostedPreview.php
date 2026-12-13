<?php

namespace App\Support\Identity;

use App\Actions\Identity\PrepareRolePreview;
use App\Enums\Localization\TranslationPermission;
use App\Models\Users\User;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as ApplicationView;
use Throwable;

/**
 * @phpstan-type Accounts array<string, array{email: string, password: string}>
 */
final readonly class HostedPreview
{
    public const COOKIE = 'jobboard_demo';

    private const HOST = 'jobboard.prus.dev';

    private const ROLES = ['admin', 'candidate', 'employer'];

    /** @param Accounts $accounts */
    private function __construct(
        private string $root,
        private string $generation,
        private array $accounts,
        private bool $transient = false,
    ) {}

    // LoadConfiguration runs after the HTTP request is bound and before any providers boot.
    public static function configure(Application $app): void
    {
        if (! $app->bound('request') || $app->environment(['local', 'testing'])) {
            return;
        }

        /** @var Request $request */
        $request = $app['request'];
        $selected = $request->cookies->has(self::COOKIE);
        $preview = self::load($app, $request);

        if ($selected) {
            if (($request->cookies->all()[self::COOKIE] ?? null) !== '1' || ! $preview) {
                // Never let a stale marker fall through to the active site's providers or session.
                $preview = new self($app->storagePath('framework/preview-unavailable'), bin2hex(random_bytes(16)), []);
            }

            $app->instance(self::class, $preview);
            $preview->isolate($app);
        }

        if ($preview && $preview->accounts !== []) {
            $app->booted(static function () use ($preview, $selected): void {
                View::composer('app', static function (ApplicationView $view) use ($preview, $selected): void {
                    if ($selected || $preview->available()) {
                        $view->with('hostedPreviewAccounts', $preview->accounts);
                    }
                });
            });
        }
    }

    private static function load(Application $app, Request $request): ?self
    {
        $config = $app['config'];
        $host = $request->getHost();
        if (! $app->isProduction() || ! $request->isSecure() || ! in_array($host, [self::HOST, 'jobboard.test'], true)
            || rtrim((string) $config->get('app.url'), '/') !== 'https://'.$host || ! $config->get('app.key')) {
            return null;
        }

        $storage = realpath($app->storagePath());
        if ($storage === false) {
            return null;
        }
        if (in_array($config->get('database.default'), ['mysql', 'mariadb'], true)) {
            return self::transient($storage, $host, (string) $config->get('app.key'));
        }
        if ($host !== self::HOST) {
            return null;
        }
        $root = $storage.'/framework/jobboard-preview';
        $ready = $root.'/ready.json';
        $database = $root.'/database.sqlite';
        if (! is_file($ready) || realpath($ready) !== $ready || ! is_file($database) || realpath($database) !== $database) {
            return null;
        }
        $marker = @stat($ready);
        $file = @stat($database);
        if (! $marker || ($marker['mode'] & 0777) !== 0600 || $marker['nlink'] !== 1 || $marker['size'] > 4096
            || ! $file || $file['nlink'] !== 1 || ! is_writable($database)
            || realpath((string) $config->get('database.connections.sqlite.database')) === $database) {
            return null;
        }

        foreach (['', '/storage/app/private', '/storage/app/public', '/storage/framework/cache/data', '/storage/framework/sessions', '/storage/framework/views', '/storage/logs'] as $directory) {
            $path = $root.$directory;
            if (realpath($path) !== $path || ! is_dir($path) || ! is_writable($path)) {
                return null;
            }
        }

        $data = json_decode((string) @file_get_contents($ready, length: 4096), true, depth: 6);
        if (($data['version'] ?? null) !== 1 || ($data['host'] ?? null) !== self::HOST
            || ! is_string($data['generation'] ?? null) || ! preg_match('/\A[a-f0-9]{32}\z/', $data['generation'])
            || ! is_array($data['accounts'] ?? null) || count($data['accounts']) !== count(self::ROLES)) {
            return null;
        }

        $accounts = [];
        foreach (self::ROLES as $role) {
            $account = $data['accounts'][$role] ?? null;
            if (($account['email'] ?? null) !== $role.'@preview.invalid' || ! is_string($account['password'] ?? null)
                || ! preg_match('/\A[a-zA-Z0-9]{20}\z/', $account['password'])) {
                return null;
            }
            $accounts[$role] = ['email' => $account['email'], 'password' => $account['password']];
        }

        return count(array_unique(array_column($accounts, 'password'))) === count(self::ROLES)
            ? new self($root, $data['generation'], $accounts) : null;
    }

    private static function transient(string $storage, string $host, string $key): ?self
    {
        $root = $storage.'/framework/jobboard-roles';
        foreach (['', '/storage', '/storage/app', '/storage/app/private', '/storage/app/public', '/storage/framework',
            '/storage/framework/cache', '/storage/framework/cache/data', '/storage/framework/sessions', '/storage/framework/views', '/storage/logs'] as $directory) {
            $path = $root.$directory;
            if ((! is_dir($path) && ! @mkdir($path, 0700) && ! is_dir($path)) || realpath($path) !== $path || ! is_writable($path)) {
                return null;
            }
        }
        $generation = substr(hash_hmac('sha256', 'jobboard-roles:'.$host, $key), 0, 32);
        $accounts = [];
        foreach (self::ROLES as $role) {
            $accounts[$role] = [
                'email' => $role.'@preview.invalid',
                'password' => substr(hash_hmac('sha256', 'jobboard-demo-login:'.$host.':'.$role, $key), 0, 20),
            ];
        }

        return new self($root, $generation, $accounts, true);
    }

    public function accepts(mixed $email): bool
    {
        return in_array($email, array_column($this->accounts, 'email'), true);
    }

    public function available(): bool
    {
        if (! $this->accounts) {
            return false;
        }

        $selected = app()->bound(self::class);
        if ($this->transient && ! $selected) {
            return true;
        }
        $connection = $selected ? 'sqlite' : 'jobboard_preview';
        try {
            if ($this->transient) {
                app(PrepareRolePreview::class)->execute($this->accounts,
                    request()->is('api/v1/public/references/*', 'api/v1/public/categories', 'api/v1/admin/references*'));
            } elseif (! $selected) {
                DB::build(['name' => $connection] + $this->database());
            }
            if (User::on($connection)->count() !== count(self::ROLES)) {
                return false;
            }
            $users = User::on($connection)->accountAvailable()->where('is_demo', true)->whereNull('two_factor_confirmed_at')
                ->whereIn('email', array_column($this->accounts, 'email'))->get(['email', 'role', 'is_admin']);

            return $users->count() === count(self::ROLES)
                && $users->every(fn (User $user): bool => ($this->accounts[$user->cabinet()]['email'] ?? null) === $user->email);
        } catch (Throwable) {
            return false;
        } finally {
            if (! $selected) {
                DB::purge($connection);
            }
        }
    }

    /** @return array<string, mixed> */
    private function database(): array
    {
        return [
            'driver' => 'sqlite', 'database' => $this->accounts && ! $this->transient ? $this->root.'/database.sqlite' : ':memory:',
            'prefix' => '', 'foreign_key_constraints' => true, 'busy_timeout' => 5000, 'transaction_mode' => 'IMMEDIATE',
        ];
    }

    private function isolate(Application $app): void
    {
        $storage = $this->root.'/storage';
        $app->useStoragePath($storage);
        $config = $app['config'];
        $key = hash_hmac('sha256', 'jobboard-preview:'.$this->generation, (string) $config->get('app.key'), true);
        $cache = $storage.'/framework/cache/data/'.$this->generation;
        $restricted = [
            'admin.technical', 'admin.security', 'admin.audit', 'admin.quality', 'admin.settings', 'admin.pii',
            'admin.messages.review', 'admin.users.export', 'admin.users.delete', TranslationPermission::ManageProviders->value,
            TranslationPermission::MachineTranslate->value, TranslationPermission::Export->value,
        ];
        $config->set([
            'app.key' => 'base64:'.base64_encode($key), 'app.previous_keys' => [], 'app.debug' => false,
            'database.default' => 'sqlite', 'database.connections' => ['sqlite' => $this->database()], 'database.redis' => [],
            'view.compiled' => $storage.'/framework/views',
            'filesystems.default' => 'local', 'filesystems.links' => [],
            'filesystems.disks' => [
                'local' => ['driver' => 'local', 'root' => $storage.'/app/private'],
                'public' => ['driver' => 'local', 'root' => $storage.'/app/public', 'visibility' => 'public'],
            ],
            'session.driver' => $this->accounts ? 'file' : 'array', 'session.files' => $storage.'/framework/sessions',
            'session.cookie' => 'jobboard_preview_session', 'session.path' => '/', 'session.domain' => null,
            'session.connection' => null, 'session.store' => null, 'session.encrypt' => true,
            'session.secure' => true, 'session.http_only' => true, 'session.same_site' => 'lax',
            'sanctum.stateful' => [parse_url($config->get('app.url'), PHP_URL_HOST)],
            'cache.default' => 'file', 'cache.prefix' => 'preview_'.$this->generation,
            'cache.stores' => [
                'file' => ['driver' => 'file', 'path' => $cache, 'lock_path' => $cache],
                'array' => ['driver' => 'array'],
            ],
            'logging.default' => 'null', 'services' => [], 'translation-providers.deepl.key' => null,
            'seo-indexing' => ['enabled' => false, 'capture' => false],
            'mail.default' => 'array', 'mail.mailers' => ['array' => ['transport' => 'array']],
            'queue.default' => 'null', 'queue.connections' => ['null' => ['driver' => 'null']],
            'cabinets.admin.levels' => array_map(static fn (array $abilities): array => array_values(array_diff($abilities, $restricted)), $config->get('cabinets.admin.levels')),
        ]);
        $app->booted(static fn () => Http::preventStrayRequests());
    }
}
