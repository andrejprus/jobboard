<?php

namespace App\Services\Applications;

use App\Data\Applications\ApplicationSubmission;
use App\Exceptions\ApiProblem;
use App\Models\Applications\Application;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ApplicationWriteRequests
{
    public function matches(Application $application, string $keyHash, ApplicationSubmission $submission, ?string $uploadFingerprint): bool
    {
        $request = DB::table('application_write_requests')->where('application_id', $application->id)
            ->where('key_hash', $keyHash)->first(['payload_hash', 'screening_schema']);
        if ($request === null) {
            return false;
        }

        // A replay uses the schema from the submitted application even if the vacancy was edited.
        $questions = json_decode($request->screening_schema, true, flags: JSON_THROW_ON_ERROR);
        if ($questions !== [] && ! hash_equals(hash('sha256', $request->screening_schema), $submission->screeningKey ?? '')) {
            throw $this->conflict();
        }
        try {
            $answers = ScreeningQuestions::validateAnswers($questions, $submission->screeningAnswers);
        } catch (ValidationException) {
            throw $this->conflict();
        }
        if (! hash_equals($request->payload_hash, $submission->fingerprint($answers, $uploadFingerprint))) {
            throw $this->conflict();
        }

        return true;
    }

    public function record(Application $application, string $keyHash, string $payloadHash, array $questions): void
    {
        DB::table('application_write_requests')->insert([
            'application_id' => $application->id,
            'key_hash' => $keyHash,
            'payload_hash' => $payloadHash,
            'screening_schema' => json_encode($questions, JSON_THROW_ON_ERROR),
        ]);
    }

    private function conflict(): ApiProblem
    {
        return ApiProblem::translated(409, 'api_errors.application_idempotency_conflict', [], 'application_idempotency_conflict');
    }
}
