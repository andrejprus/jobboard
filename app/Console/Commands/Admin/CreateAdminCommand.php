<?php

namespace App\Console\Commands\Admin;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Cabinets\AdminLevel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The only way to create an administrator besides the local/testing AdminSeeder: there is no API for it.
 */
class CreateAdminCommand extends Command
{
    protected $signature = 'admin:create
        {email : E-mail address of the new administrator}
        {name? : Display name (default: Administrator)}
        {--level=owner : Admin level: owner, moderator, technical or analyst}
        {--password= : Password (prefer the hidden prompt; a value here ends up in the shell history)}';

    protected $description = 'Create an administrator account';

    public function handle(AuditLogger $audit): int
    {
        $password = $this->option('password') ?? $this->askForPassword();

        if ($password === null) {
            $this->error('No password given: pass --password or run the command interactively.');

            return self::FAILURE;
        }

        // A public deployment needs a stronger password than a local one.
        $minimum = app()->environment('local') ? 8 : 12;

        $validator = Validator::make([
            'email' => $this->argument('email'),
            'password' => $password,
            'level' => $this->option('level'),
        ], [
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', "min:{$minimum}"],
            'level' => ['required', Rule::enum(AdminLevel::class)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $admin = new User([
            'name' => $this->argument('name') ?? 'Administrator',
            'email' => $this->argument('email'),
            'password' => $password,
        ]);
        // Not mass assignable on purpose. `employer` is only the placeholder of the stored role (see User::cabinet()).
        $admin->forceFill([
            'role' => 'employer',
            'is_admin' => true,
            'admin_level' => $this->option('level'),
            'email_verified_at' => now(),
        ])->save();

        $audit->record('admin.created', $admin, ['via' => 'artisan', 'level' => $this->option('level')]);
        $this->info("Administrator {$admin->email} created with level {$this->option('level')}.");

        return self::SUCCESS;
    }

    private function askForPassword(): ?string
    {
        if (! $this->input->isInteractive()) {
            return null;
        }

        $password = $this->secret('Password');

        while ($password !== $this->secret('Confirm password')) {
            $this->error('The passwords do not match.');
            $password = $this->secret('Password');
        }

        return $password;
    }
}
