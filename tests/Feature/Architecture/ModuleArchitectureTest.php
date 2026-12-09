<?php

namespace Tests\Feature\Architecture;

use JobBoard\Architecture\ModuleArchitecture;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../tools/architecture/modules.php';

final class ModuleArchitectureTest extends TestCase
{
    public function test_a_cycle_is_rejected_even_when_the_individual_exports_are_declared(): void
    {
        self::assertSame(['Jobs', 'Candidates', 'Jobs'], ModuleArchitecture::dependencyCycle([
            'Jobs' => ['Candidates'], 'Candidates' => ['Jobs'],
        ]));
        self::assertNull(ModuleArchitecture::dependencyCycle(['Jobs' => ['Candidates']]));
    }

    public function test_private_services_and_undeclared_consumers_are_detected_with_aliases_and_fully_qualified_names(): void
    {
        $architecture = new ModuleArchitecture([
            'App\\Queries\\Jobs\\PublishedJobs' => ['Candidates'],
        ]);
        $findings = $architecture->inspect('Candidates', <<<'PHP'
            <?php
            namespace App\Services\Candidates;
            use App\Queries\Jobs\PublishedJobs as Jobs;
            use App\Services\Jobs\JobDrafts as Drafts;
            final class Discovery {
                public function __construct(Jobs $jobs, Drafts $drafts, \App\Services\Identity\Passwords $passwords) {}
            }
            PHP);

        self::assertSame(['App\\Services\\Identity\\Passwords', 'App\\Services\\Jobs\\JobDrafts'], $findings);
        self::assertSame(['App\\Queries\\Jobs\\PublishedJobs'], $architecture->inspect('Companies', '<?php new \\App\\Queries\\Jobs\\PublishedJobs();'));
        self::assertSame([], $architecture->inspect('Jobs', '<?php new \\App\\Services\\Jobs\\JobDrafts();'));
    }
}
