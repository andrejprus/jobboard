<?php

namespace App\Services\Resumes;

use App\Data\Resumes\ResumeDocumentData;
use App\Exceptions\ApiProblem;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeVersion;
use App\Models\Resumes\ResumeWriteRequest;
use App\Models\Users\User;
use App\Rules\Resumes\ResumeOccupation;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class ResumeVersionWriter
{
    /** @param Closure(): Resume $prepareResume */
    public function write(int $ownerId, ResumeDocumentData $input, string $language, Closure $prepareResume, ?string $key, ?int $targetId = null, array $metadata = []): Resume
    {
        $request = $key === null ? null : [
            'user_id' => $ownerId,
            'key_hash' => hash('sha256', ($targetId === null ? 'upload' : "version:{$targetId}")."\0".$key),
            'payload_hash' => $this->fingerprint($input, $metadata),
        ];
        if ($request !== null && ($resume = $this->replay($request)) !== null) {
            return $resume;
        }

        $selection = ResumeOccupation::only($input->content);
        // Clients predating the catalogue omit all three fields. Explicit nulls clear the selection.
        if ($selection === [] && $targetId !== null) {
            $latest = ResumeVersion::query()->where('resume_id', $targetId)
                ->whereRelation('resume', 'user_id', $ownerId)->latest('version')->first(['content']);
            $selection = ResumeOccupation::only($latest?->content);
        }
        $occupation = ResumeOccupation::resolve($selection);
        $document = ResumeDocument::persist($input->withOccupation($occupation), $language) + ['language' => $language];
        $written = false;
        try {
            [$resume, $written] = DB::transaction(function () use ($ownerId, $document, $prepareResume, $request) {
                $owner = User::query()->lockForUpdate()->findOrFail($ownerId);
                abort_unless($owner->isSeeker() && ! $owner->isBlocked(), 403);

                if ($request !== null && ($resume = $this->replay($request)) !== null) {
                    return [$resume, false];
                }

                $resume = $prepareResume();
                ResumeOccupation::resolve($document['content'] ?? []);
                $resume->versions()->create([...$document, 'version' => (int) $resume->versions()->max('version') + 1]);
                $resume->touch();
                if ($request !== null) {
                    ResumeWriteRequest::query()->insert([...$request, 'resume_id' => $resume->id]);
                }

                return [$resume, true];
            }, attempts: 3);

            if ($written && DB::transactionLevel() > 0) {
                DB::afterRollBack(static fn () => Storage::disk('local')->delete($document['path']));
            }

            return $resume;
        } catch (UniqueConstraintViolationException $exception) {
            if ($request !== null && ($resume = $this->replay($request)) !== null) {
                return $resume;
            }

            throw $exception;
        } finally {
            if (! $written) {
                Storage::disk('local')->delete($document['path']);
            }
        }
    }

    /** @param array{user_id: int, key_hash: string, payload_hash: string} $request */
    private function replay(array $request): ?Resume
    {
        $written = ResumeWriteRequest::query()->where('user_id', $request['user_id'])
            ->where('key_hash', $request['key_hash'])->first(['payload_hash', 'resume_id']);
        if ($written === null) {
            return null;
        }

        ApiProblem::unless(hash_equals($written->payload_hash, $request['payload_hash']), 409, 'career_validation.resume_replay_conflict');

        return Resume::query()->where('user_id', $request['user_id'])->findOrFail($written->resume_id);
    }

    private function fingerprint(ResumeDocumentData $input, array $metadata): string
    {
        if ($input->file !== null) {
            $checksum = hash_file('sha256', $input->file->getPathname());
            abort_unless(is_string($checksum), 500);
            $document = ['file' => $checksum, 'filename' => $input->file->getClientOriginalName()];
            if ($input->content !== []) {
                $document['occupation'] = $this->canonical($input->content);
            }
        } else {
            $document = ['content' => $this->canonical($input->content), 'template' => $input->template->value];
        }

        return hash('sha256', json_encode([$metadata, $document], JSON_THROW_ON_ERROR));
    }

    private function canonical(array $values): array
    {
        if (! array_is_list($values)) {
            ksort($values);
        }

        return array_map(fn (mixed $value) => is_array($value) ? $this->canonical($value) : $value, $values);
    }
}
