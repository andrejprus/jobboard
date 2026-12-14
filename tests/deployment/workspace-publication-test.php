<?php

declare(strict_types=1);

use App\Models\Companies\Company;
use App\Models\Users\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;

if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== ':memory:') {
    exit(1);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
require 'tools/deployment/merge-release-data.php';
foreach (['records', 'workspace', 'compare', 'write'] as $module) {
    require 'tools/deployment/installation-'.$module.'.php';
}
$db = app('db')->connection();
installationRequire($app->environment('testing') && $db->getDriverName() === 'sqlite' && $db->getDatabaseName() === ':memory:', 'unsafe environment');
$schema = $db->getSchemaBuilder();
$schema->create('deployment_data_links', static function (Blueprint $table): void {
    foreach (['source', 'table_name', 'source_key', 'target_key', 'field_hashes'] as $field) {
        $table->string($field);
    }
    $table->primary(['source', 'table_name', 'source_key']);
});
$schema->create('users', static function (Blueprint $table): void {
    $table->id();
    $table->string('email')->unique();
    $table->string('name');
    $table->string('role');
    $table->string('password');
    $table->string('remember_token')->nullable();
});
$schema->create('companies', static function (Blueprint $table): void {
    $table->id();
    $table->string('name');
    $table->foreignId('user_id')->constrained();
});
$paired = ['admin' => 6, 'candidate' => 8, 'employer' => 9];
$users = publicationMap(['admin' => 2, 'candidate' => 6, 'employer' => 4], $paired);
installationRequire($users === [2 => 6, 6 => 8, 4 => 9, 8 => 2, 9 => 4], 'identity permutation');
$maps = ['users' => $users, 'categories' => [20 => 50], 'skills' => [9 => 15], 'reference_entries' => [12 => 110]];
$entry = publicationProject('job_form_details', ['data' => '{"category_id":20,"profession_id":12,"required_skill_ids":[9]}'], [], $maps);
installationRequire(json_decode($entry['data'], true) === ['category_id' => 50, 'profession_id' => 110, 'required_skill_ids' => [15]], 'nested references');
$media = publicationProject('media_attachments', ['attachable_type' => 'App\\Models\\Category', 'attachable_id' => 20], [], $maps);
installationRequire($media['attachable_id'] === 50, 'media identity');
$profile = publicationProfileFields(['user_id' => 8, 'data' => '{"headline":"Writer"}'], ['locale' => 'en', 'other' => 1], 8);
installationRequire($profile === ['headline' => 'Writer', 'other' => 1], 'stale paired profile');
$login = ['email' => 'owner@example.test', 'id' => 9, 'name' => 'Original', 'role' => 'employer'];
deploymentDataQuery($db, 'users')->insert($login + ['password' => 'server-only', 'remember_token' => 'test-only']);
$meta = publicationSchema($db);
installationRequire($meta['users']['columns'] === ['email', 'id', 'name', 'role'], 'secret exported');
$publish = static function (string $table, array $rows) use ($db, $meta, $paired): array {
    $passwords = [];

    return publicationWriteTable($db, $table, $meta[$table], $rows, $paired, $passwords);
};
$publish('users', [['owner@example.test', 9, 'New', 'employer']]);
$account = deploymentDataQuery($db, 'users')->firstOrFail();
installationRequire($account->name === 'New' && $account->remember_token === 'test-only' && $account->password === 'server-only', 'authentication changed');
$company = publicationProject('companies', ['id' => 5, 'name' => 'One', 'user_id' => 4], ['user_id' => 'users'], $maps);
installationRequire($company['user_id'] === 9, 'wrong owner');
$rows = [array_values($company)];
installationRequire($publish('companies', $rows)['inserted'] === 1, 'new company');
deploymentDataQuery($db, 'companies')->insert(['id' => 22, 'name' => 'Independent', 'user_id' => 9]);
$repeat = $publish('companies', $rows);
installationRequire($repeat === ['inserted' => 0, 'updated' => 0, 'verified' => 1, 'extra' => 1], 'repeat changed data');
$rows[0][1] = 'Two';
installationRequire($publish('companies', $rows)['updated'] === 1, 'edit not published');
try {
    $db->transaction(function () use ($publish): void {
        $publish('companies', [[5, 'Rollback', 9]]);
        $publish('users', [['owner@example.test', 9, 'New', 'admin']]);
    });
    throw new RuntimeException('role change accepted');
} catch (InstallationMismatch $e) {
    installationRequire($e->getMessage() === 'account identity or access conflict', 'wrong rejection');
}
installationRequire(deploymentDataQuery($db, 'companies')->whereKey(5)->value('name') === 'Two', 'rollback failed');
deploymentDataQuery($db, 'companies')->whereKey(5)->update(['name' => 'Remote']);
try {
    $publish('companies', $rows);
    throw new RuntimeException('concurrent edit lost');
} catch (InstallationMismatch $e) {
    installationRequire($e->getMessage() === 'destination changed companies', 'unexpected rejection');
}
installationRequire(deploymentDataQuery($db, 'companies')->whereKey(5)->value('name') === 'Remote', 'overwrote remote company');
// An independent registration must survive publication and remain visible to the live dashboard.
deploymentDataQuery($db, 'users')->insert(['id' => 28, 'email' => 'new@example.test', 'name' => 'New registration',
    'role' => 'candidate', 'password' => 'separate']);
$allUsers = static fn (): array => User::query()->orderBy('id')->pluck('id')->all();
installationRequire($allUsers() === [9, 28], 'missing independent account');
installationRequire(publicationForSharedUsers([28], $allUsers) === [9], 'independent registration skewed comparison');
installationRequire($allUsers() === [9, 28], 'dashboard changed after comparison');
try {
    publicationForSharedUsers([28], static function (): never {
        throw new InstallationMismatch('comparison interrupted');
    });
} catch (InstallationMismatch $error) {
    installationRequire($error->getMessage() === 'comparison interrupted', 'unrelated error');
}
installationRequire($allUsers() === [9, 28], 'user filter leaked on error');
$companies = static fn (): array => Company::query()->orderBy('id')->pluck('id')->all();
installationRequire(publicationForSharedUsers([], $companies, [22]) === [5] && $companies() === [5, 22], 'company filter leaked');
$identity = publicationIdentities($db)['users'];
installationRequire($identity === ['mapped' => [], 'occupied' => [28], 'last' => 28], 'unexpected independent user keys');
installationRequire(publicationAllocate([9, 28], $identity) === [28 => 29], 'independent identity reused');
$identity['mapped'] = [28 => '29'];
installationRequire(publicationAllocate([9, 28, 29], $identity) === [28 => 29, 29 => 30], 'collision on repeat');
$profile = publicationProject('company_profiles', ['company_id' => 22], ['company_id' => 'companies'], ['companies' => [22 => 23]]);
installationRequire($profile['company_id'] === 23, 'new company identity not propagated');
echo 'verified';
