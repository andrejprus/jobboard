<?php

namespace Tests\Feature\VersionedApi\Idempotency;

use App\Data\Applications\ApplicationSubmission;
use PHPUnit\Framework\TestCase;

final class ApplicationSubmissionFingerprintTest extends TestCase
{
    public function test_fingerprint_distinguishes_versions_and_checks_each_answer(): void
    {
        $submission = new ApplicationSubmission(resumeVersionId: 7);
        $screening = [
            ['id' => 'experience', 'question' => 'Years?', 'answer' => 3.0],
            ['id' => 'stack', 'question' => 'Tools?', 'answer' => ['PHP', 'Vue']],
        ];
        $fingerprint = $submission->fingerprint($screening, null);

        $this->assertSame($fingerprint, $submission->fingerprint([
            $screening[0], [...$screening[1], 'answer' => ['Vue', 'PHP']],
        ], null));
        $this->assertNotSame($fingerprint, $submission->fingerprint([
            [...$screening[0], 'answer' => 4.0], $screening[1],
        ], null));
        $this->assertNotSame($fingerprint, (new ApplicationSubmission(resumeVersionId: 8))->fingerprint($screening, null));
    }
}
