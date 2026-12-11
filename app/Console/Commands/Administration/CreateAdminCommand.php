<?php

namespace App\Console\Commands\Administration;

use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\UserRole;
use App\Models\Users\User;
use App\Rules\Fields;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\RuleSet;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * The only way to create an administrator besides the local/testing AdminSeeder: there is no API for it.
 */
class CreateAdminCommand extends Command
{
    protected $name = 'admin:create';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.admin.description'));
    }

    /** @return list<InputArgument> */
    protected function getArguments(): array
    {
        return [
            new InputArgument('email', InputArgument::REQUIRED, __('console.admin.email')),
            new InputArgument('name', InputArgument::OPTIONAL, __('console.admin.name', ['name' => __('console.admin.default_name')])),
        ];
    }

    /** @return list<InputOption> */
    protected function getOptions(): array
    {
        return [
            new InputOption('level', null, InputOption::VALUE_OPTIONAL, __('console.admin.level'), 'owner'),
            new InputOption('password', null, InputOption::VALUE_OPTIONAL, __('console.admin.password_help')),
        ];
    }

    public function handle(AuditLogger $audit): int
    {
        $password = $this->option('password') ?? $this->askForPassword();

        if ($password === null) {
            $this->error(__('console.admin.password_required'));

            return self::FAILURE;
        }

        // A public deployment needs a stronger password than a local one.
        $minimum = app()->environment('local') ? 8 : 12;

        $result = RuleSet::from([
            'email' => Fields::email(255)->required()->rule(Rule::unique(User::class, 'email')),
            'password' => FluentRule::string()->required()->min($minimum),
            'level' => FluentRule::field()->required()->rule(Rule::enum(AdminLevel::class)),
        ])->check([
            'email' => $this->argument('email'),
            'password' => $password,
            'level' => $this->option('level'),
        ]);

        if ($result->fails()) {
            foreach ($result->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $admin = new User([
            'name' => $this->argument('name') ?? __('console.admin.default_name'),
            'email' => $this->argument('email'),
            'password' => $password,
        ]);
        // Not mass assignable on purpose. `employer` is only the placeholder of the stored role (see User::cabinet()).
        $admin->forceFill([
            'role' => UserRole::Employer,
            'is_admin' => true,
            'admin_level' => $this->option('level'),
            'email_verified_at' => now(),
        ])->save();

        $audit->record('admin.created', $admin, ['via' => 'artisan', 'level' => $this->option('level')]);
        $this->info(__('console.admin.created', ['email' => $admin->email, 'level' => $this->option('level')]));

        return self::SUCCESS;
    }

    private function askForPassword(): ?string
    {
        if (! $this->input->isInteractive()) {
            return null;
        }

        $password = $this->secret(__('console.admin.password'));

        while ($password !== $this->secret(__('console.admin.confirm_password'))) {
            $this->error(__('console.admin.password_mismatch'));
            $password = $this->secret(__('console.admin.password'));
        }

        return $password;
    }
}
