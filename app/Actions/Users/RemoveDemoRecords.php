<?php

namespace App\Actions\Users;

use App\Models\Applications\Application;
use App\Models as M;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Media\MediaAttachment;
use App\Models\Settings\DeploymentDataLink;
use App\Models\Settings\PrivateImportRecord;
use App\Models\Users\User;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sources have independent key spaces. Only follow explicitly owned records, in parent-first order.
 * Mixed ownership in a live cascade blocks the operation. Mixed queue records remain quarantined.
 */
final class RemoveDemoRecords
{
    private const OWNERS = [
        Company::class => ['user_id' => User::class],
        JobListing::class => ['company_id' => Company::class],
        M\Resumes\Resume::class => ['user_id' => User::class],
        M\Resumes\ResumeVersion::class => ['resume_id' => M\Resumes\Resume::class],
        Application::class => ['job_id' => JobListing::class, 'user_id' => User::class, 'resume_version_id' => M\Resumes\ResumeVersion::class],
        M\CandidateProfiles\Profile::class => ['user_id' => User::class],
        M\CandidateProfiles\ProfileEntry::class => ['user_id' => User::class],
        M\Settings\UserSetting::class => ['user_id' => User::class],
        M\CompanyTeams\CompanyMember::class => ['company_id' => Company::class, 'user_id' => User::class],
        M\Companies\CompanyProfile::class => ['company_id' => Company::class, 'parent_company_id' => Company::class],
        M\Companies\CompanyOffice::class => ['company_id' => Company::class],
        M\Companies\CompanyContact::class => ['company_id' => Company::class],
        M\Companies\CompanySocialLink::class => ['company_id' => Company::class],
        M\Companies\CompanyCatalogSelection::class => ['company_id' => Company::class],
        M\Companies\CompanyHiringStage::class => ['company_id' => Company::class],
        M\Companies\CompanyCertification::class => ['company_id' => Company::class],
        M\Companies\CompanyDocument::class => ['company_id' => Company::class, 'uploaded_by' => User::class],
        M\Verification\CompanyVerificationDocument::class => ['company_id' => Company::class, 'uploaded_by' => User::class],
        M\Jobs\JobFormDepartment::class => ['company_id' => Company::class],
        M\Jobs\JobFormDetails::class => ['job_id' => JobListing::class],
        M\Jobs\JobSkill::class => ['job_listing_id' => JobListing::class],
        M\Jobs\JobFormDraft::class => ['company_id' => Company::class, 'created_by' => User::class, 'job_id' => JobListing::class, 'published_job_id' => JobListing::class, 'copied_from_id' => JobListing::class],
        M\Messaging\Conversation::class => ['employer_id' => User::class, 'seeker_id' => User::class, 'company_id' => Company::class, 'job_listing_id' => JobListing::class],
        M\Messaging\Message::class => ['conversation_id' => M\Messaging\Conversation::class, 'sender_id' => User::class],
        M\Messaging\MessageAttachment::class => ['message_id' => M\Messaging\Message::class],
        M\Interviews\RecruitmentInterview::class => ['company_id' => Company::class, 'application_id' => Application::class, 'organizer_id' => User::class],
        M\JobOffers\RecruitmentOffer::class => ['company_id' => Company::class, 'application_id' => Application::class],
        M\Notifications\CabinetNotification::class => ['user_id' => User::class, 'company_id' => Company::class],
        M\Notifications\RecruitmentActivity::class => ['company_id' => Company::class, 'actor_id' => User::class],
        M\Notifications\CandidateActivityEvent::class => ['user_id' => User::class, 'company_id' => Company::class, 'actor_id' => User::class],
        M\Notifications\ResumeAlert::class => ['user_id' => User::class, 'company_id' => Company::class],
        M\Notifications\SavedSearchDelivery::class => ['user_id' => User::class, 'company_id' => Company::class],
        M\SavedSearches\SavedSearch::class => ['user_id' => User::class],
        M\AtsPipeline\RecruitmentCase::class => ['application_id' => Application::class, 'company_id' => Company::class, 'assigned_to' => User::class],
        M\AtsPipeline\RecruitmentStageTransition::class => ['application_id' => Application::class, 'company_id' => Company::class, 'actor_id' => User::class],
        M\TalentPools\RecruitmentTalentList::class => ['company_id' => Company::class],
        M\TalentPools\RecruitmentTalentEntry::class => ['application_id' => Application::class, 'list_id' => M\TalentPools\RecruitmentTalentList::class],
        M\Candidates\RecruitmentCandidateList::class => ['user_id' => User::class, 'company_id' => Company::class],
    ];

    /** Relations with composite keys and supplementary references that can cross an account boundary. */
    private const GUARDS = [
        M\Favorites\CandidateFavorite::class => ['user_id' => User::class, 'job_id' => JobListing::class],
        M\Messaging\ChatContactBlock::class => ['blocker_id' => User::class, 'blocked_id' => User::class],
        M\CompanyTeams\CompanyInvitation::class => ['company_id' => Company::class, 'user_id' => User::class, 'invited_by' => User::class],
        M\CompanyTeams\CompanyMemberJob::class => ['job_id' => JobListing::class, 'company_member_id' => M\CompanyTeams\CompanyMember::class],
        M\Resumes\ResumeGrant::class => ['resume_version_id' => M\Resumes\ResumeVersion::class, 'company_id' => Company::class],
        M\Notifications\RecruitmentNotificationRead::class => ['user_id' => User::class, 'company_id' => Company::class],
        M\Candidates\RecruitmentSavedCandidate::class => ['user_id' => User::class, 'candidate_id' => User::class, 'company_id' => Company::class],
        M\Candidates\RecruitmentCandidateListMember::class => ['candidate_id' => User::class, 'list_id' => M\Candidates\RecruitmentCandidateList::class],
        M\Media\RecruitmentDocument::class => ['company_id' => Company::class, 'application_id' => Application::class, 'job_id' => JobListing::class, 'candidate_id' => User::class, 'uploaded_by' => User::class],
        M\Jobs\RecruitmentJobDetail::class => ['company_id' => Company::class, 'job_id' => JobListing::class, 'assigned_to' => User::class],
        M\Tasks\RecruitmentTask::class => ['company_id' => Company::class, 'application_id' => Application::class, 'job_id' => JobListing::class, 'assigned_to' => User::class],
        M\AtsPipeline\RecruitmentNote::class => ['application_id' => Application::class, 'author_id' => User::class],
        M\Recruitment\RecruitmentScorecard::class => ['application_id' => Application::class, 'author_id' => User::class],
        M\Identity\OnboardingProgress::class => ['user_id' => User::class, 'company_id' => Company::class],
    ];

    public function handle(?string $confirmation = null): array
    {
        if ($confirmation === null) {
            return $this->plan(false)['report'];
        }

        return DB::transaction(function () use ($confirmation): array {
            $plan = $this->plan(true);
            $report = $plan['report'];
            if (! $report['confirmation'] || ! hash_equals($report['confirmation'], $confirmation)) {
                throw new DomainException('The removal plan changed or contains unresolved relationships.');
            }
            $ids = $plan['users'];
            foreach (array_chunk($plan['queue'], 400) as $chunk) {
                if (PrivateImportRecord::query()->whereKey($chunk)->delete() !== count($chunk)) {
                    throw new DomainException('Queue changed during cleanup.');
                }
            }
            if ($ids) {
                MediaAttachment::query()->whereKey($plan['attachments'])->delete();
                PersonalAccessToken::query()->where('tokenable_type', (new User)->getMorphClass())->whereIn('tokenable_id', $ids)->delete();
                M\Users\DatabaseSession::query()->whereIn('user_id', $ids)->delete();
                $companies = array_keys($plan['owned'][Company::class] ?? []);
                if (Company::query()->whereKey($companies)->whereIn('user_id', $ids)->delete() !== count($companies)) {
                    throw new DomainException('Company ownership changed during cleanup.');
                }
                if (User::query()->whereKey($ids)->where('is_admin', false)->whereNull('admin_level')->delete() !== count($ids)) {
                    throw new DomainException('Account protection blocked cleanup.');
                }
                foreach ($plan['owned'] as $model => $keys) {
                    if ($model::query()->whereKey(array_keys($keys))->exists()) {
                        throw new DomainException('Dependent records remain. Cleanup cancelled.');
                    }
                }
            }

            return [...$report, 'applied' => true, 'confirmation' => null];
        });
    }

    private function plan(bool $lock): array
    {
        $blocked = [];
        $proof = hash_init('sha256');
        $legacy = [];
        $active = $this->activeAccounts($lock, $legacy);
        $users = array_keys($active);
        $owned = [User::class => $active];
        $totals = [(new User)->getTable() => count($users)];
        foreach (self::OWNERS + self::GUARDS as $class => $columns) {
            $query = $this->affected($class, $columns, $owned, $lock);
            if (! $query) {
                continue;
            }
            $model = $query->getModel();
            $key = $model->getKeyName();
            $fields = array_keys($columns);
            if (isset(self::OWNERS[$class])) {
                $fields[] = $key;
            }
            foreach (array_unique($fields) as $field) {
                $query->orderBy($field);
            }
            foreach ($query->select($fields)->cursor() as $item) {
                $row = $item->getAttributes();
                if (! $this->belongs($row, $columns, $owned)) {
                    $blocked[$model->getTable()] = ($blocked[$model->getTable()] ?? 0) + 1;

                    continue;
                }
                if (isset(self::OWNERS[$class])) {
                    $owned[$class][$row[$key]] = true;
                }
                $name = $model->getTable();
                $totals[$name] = ($totals[$name] ?? 0) + 1;
                hash_update($proof, $class.json_encode($row, JSON_THROW_ON_ERROR));
            }
        }

        $attachments = $this->media($owned, $blocked, $lock);
        $totals[(new MediaAttachment)->getTable()] = count($attachments);
        if ($users) {
            $totals[(new User)->skills()->getTable()] = User::query()->whereKey($users)->withCount('skills')->get(['id'])->sum('skills_count');
        }
        $this->protect($owned, $blocked, $lock);
        $queued = [];
        $removed = [];
        $kept = $retainedMedia = [];
        try {
            $this->queue($lock, $legacy, $owned, $queued, $removed, $kept, $retainedMedia, $proof);
        } catch (DecryptException) {
            $blocked['queue_key_unavailable'] = true;
        }

        hash_update($proof, json_encode([$users, $attachments, $totals, $removed, $queued], JSON_THROW_ON_ERROR));
        $report = [
            'applied' => false, 'active' => $totals, 'legacy' => count($legacy),
            'queue_remove' => $removed, 'queue_keep' => $kept, 'queue_media_keep' => $retainedMedia, 'queued' => count($queued),
            'blocked' => $blocked, 'confirmation' => $blocked ? null : hash_final($proof),
        ];

        return compact('report', 'users', 'attachments', 'owned') + ['queue' => $queued];
    }

    private function activeAccounts(bool $lock, array &$legacy): array
    {
        $anchor = Company::query()->where('slug', 'tech-corp')->whereRelation('user', 'is_demo', true)->first();
        $batch = $anchor?->getRawOriginal('created_at');
        $query = User::query()->select(['id', 'name', 'email', 'role', 'created_at', 'updated_at', 'is_demo', 'is_admin', 'admin_level', 'password', 'blocked_at', 'account_deleted_at', 'last_login_at', 'two_factor_confirmed_at', 'terms_accepted_at'])->where('is_admin', false)->whereNull('admin_level')
            ->where(fn (Builder $q) => $q->where('is_demo', true)->when($batch, fn (Builder $q) => $q->orWhere('created_at', $batch)))
            ->withCount('skills')->with(['company:id,user_id,name,slug,created_at', 'company.jobs:id,company_id,created_at'])->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $accounts = $query->get();
        $ids = [];
        $owners = $candidates = [];
        $records = [];
        foreach ($accounts as $user) {
            $row = $user->getAttributes();
            if ($this->seededAccount($row)) {
                $ids[$user->id] = true;

                continue;
            }
            if (! $batch || $user->is_demo || $row['created_at'] !== $batch || $row['updated_at'] !== $batch
                || $user->last_login_at || $user->terms_accepted_at || $user->two_factor_confirmed_at || $user->isBlocked()
                || ! preg_match('/@example\.(com|net|org)$/iD', $user->email)) {
                continue;
            }
            if ($user->isEmployer() && $user->company && $user->company->jobs->count() >= 2 && $user->company->jobs->count() <= 6
                && $user->company->getRawOriginal('created_at') === $batch
                && $user->company->jobs->every(fn (JobListing $job) => $job->getRawOriginal('created_at') === $batch)
                && preg_match('/^'.preg_quote(Str::slug($user->company->name), '/').'-[A-Za-z0-9]{4}$/D', $user->company->slug)) {
                $owners[$user->id] = true;
            } elseif ($user->isSeeker() && $user->skills_count >= 2 && $user->skills_count <= 5) {
                $candidates[$user->id] = true;
            } else {
                continue;
            }
            $records[$user->id] = $row;
        }

        // Old fixtures predate is_demo. Require the exact cohort and the imported account's unchanged identity and credential hashes.
        if (! isset($ids[$anchor?->user_id]) || count($owners) !== 20 || count($candidates) !== 10) {
            return $ids;
        }
        $matched = [];
        foreach (DeploymentDataLink::query()->where('table_name', (new User)->getTable())->cursor() as $link) {
            $target = json_decode($link->target_key, true, flags: JSON_THROW_ON_ERROR);
            $row = $records[$target['id'] ?? null] ?? null;
            if (! $row || ($target['created_at'] ?? null) !== $batch) {
                continue;
            }
            $hashes = json_decode($link->field_hashes, true, flags: JSON_THROW_ON_ERROR);
            foreach (['name', 'email', 'role', 'created_at', 'password'] as $field) {
                $hash = hash('sha256', json_encode($row[$field], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
                if (! hash_equals($hashes[$field][1] ?? '', $hash)) {
                    continue 2;
                }
            }
            $matched[$row['id']] = true;
        }
        if (count($matched) === count($records)) {
            foreach ($records as $row) {
                $legacy[$this->identity($row)] = true;
            }
            $ids += $matched;
        }

        return $ids;
    }

    private function identity(array $row): string
    {
        return hash('sha256', json_encode(array_map(fn ($field) => $row[$field] ?? null, ['name', 'email', 'role', 'created_at']), JSON_THROW_ON_ERROR));
    }

    private function seededAccount(array $row, bool $queue = false): bool
    {
        if (empty($row['is_demo'])) {
            return false;
        }
        $email = $row['email'] ?? '';
        if (! empty($row['is_admin']) || ! empty($row['admin_level'])) {
            $roles = ['moderator' => 'moderator', 'translator' => 'translator', 'reviewer' => 'translation_reviewer'];
            $key = Str::before($email, '@');

            return $queue && isset($roles[$key]) && $email === $key.'@demo.jobboard.test'
                && ($row['name'] ?? '') === 'Demo '.ucfirst($key) && $row['admin_level'] === $roles[$key];
        }
        if (! in_array($row['role'] ?? '', ['employer', 'seeker'], true)) {
            return false;
        }
        foreach (['employer' => 'Test Employer', 'candidate' => 'Test Seeker'] as $cabinet => $name) {
            if ($email === config("identity.development_sign_in.$cabinet.email") && ($row['name'] ?? '') === $name) {
                return true;
            }
        }

        return (bool) preg_match('/^(?:(?:owner-\d+|candidate-\d+|portfolio-candidate-\d+|talent-pool-[a-z-]+|hiring-(?:employer|candidate|manager)|hr-manager|recruiter|interviewer|employee)@demo\.jobboard\.test|[a-z0-9-]+@companies\.demo\.jobboard\.test|team-\d+@[a-z0-9-]+\.example)$/D', $email);
    }

    private function affected(string $class, array $columns, array $owned, bool $lock): ?Builder
    {
        $ids = [];
        foreach ($columns as $field => $parent) {
            if (! empty($owned[$parent])) {
                $ids[$field] = array_keys($owned[$parent]);
            }
        }
        if (! $ids) {
            return null;
        }
        $query = $class::query()->where(function (Builder $query) use ($ids): void {
            foreach ($ids as $field => $keys) {
                $query->orWhereIn($field, $keys);
            }
        });

        return $lock ? $query->lockForUpdate() : $query;
    }

    private function belongs(array $row, array $columns, array $owned): bool
    {
        $linked = false;
        foreach ($columns as $field => $parent) {
            if (isset($row[$field])) {
                if (! isset($owned[$parent][$row[$field]])) {
                    return false;
                }
                $linked = true;
            }
        }

        return $linked;
    }

    private function morphs(array $owned): array
    {
        $map = [];
        foreach ([User::class, Company::class, JobListing::class, M\CandidateProfiles\Profile::class, Application::class] as $class) {
            $key = (new $class)->getMorphClass();
            $map[$key] = $map[$class] = $owned[$class] ?? [];
        }

        return $map;
    }

    private function media(array $owned, array &$blocked, bool $lock): array
    {
        $attachments = [];
        foreach ($this->morphs($owned) as $type => $ids) {
            if (! $ids) {
                continue;
            }
            $query = MediaAttachment::query()->where('attachable_type', $type)->whereIn('attachable_id', array_keys($ids))->with('asset');
            if ($lock) {
                $query->lockForUpdate();
            }
            foreach ($query->get() as $row) {
                if (! $row->asset?->synthetic) {
                    $blocked['unverified_media'] = true;
                } else {
                    $attachments[] = $row->id;
                }
            }
            if (M\Moderation\Report::query()->where('reportable_type', $type)->whereIn('reportable_id', array_keys($ids))->exists()) {
                $blocked['reported_subject'] = true;
            }
        }
        sort($attachments);

        return $attachments;
    }

    private function protect(array $owned, array &$blocked, bool $lock): void
    {
        foreach ([
            M\Moderation\Report::class => ['reporter_id' => User::class],
            M\Users\CandidatePrivacyRequest::class => ['user_id' => User::class],
            M\JobCategories\ProfessionSuggestion::class => ['author_id' => User::class, 'company_id' => Company::class],
            M\TranslationManagement\TranslationTask::class => ['actor_id' => User::class],
            M\Localization\TranslatorGrant::class => ['user_id' => User::class],
        ] as $model => $columns) {
            if ($this->affected($model, $columns, $owned, $lock)?->exists()) {
                $blocked[(new $model)->getTable()] = true;
            }
        }
    }

    /** Identical jobs were omitted from the import queue. Recover only verified mappings to live fixtures. */
    private function importedJobs(array $live, bool $lock): array
    {
        $ids = array_keys($live[JobListing::class] ?? []);
        if (! $ids) {
            return [];
        }
        $jobs = JobListing::query()->whereKey($ids)->get(['id', 'company_id', 'created_at'])->keyBy('id');
        $links = DeploymentDataLink::query()->where('table_name', (new JobListing)->getTable());
        if ($lock) {
            $links->lockForUpdate();
        }
        $verified = [];
        foreach ($links->cursor() as $link) {
            $source = json_decode($link->source_key, true, flags: JSON_THROW_ON_ERROR);
            $target = json_decode($link->target_key, true, flags: JSON_THROW_ON_ERROR);
            $job = $jobs->get($target['id'] ?? null);
            if (! $job || $source !== $target || ($target['created_at'] ?? null) !== $job->getRawOriginal('created_at')
                || ! isset($live[Company::class][$job->company_id])) {
                continue;
            }
            $hashes = json_decode($link->field_hashes, true, flags: JSON_THROW_ON_ERROR);
            if (hash_equals($hashes['company_id'][1] ?? '', hash('sha256', json_encode($job->company_id, JSON_THROW_ON_ERROR)))) {
                $verified[$link->source][$source['id']] = true;
            }
        }

        return $verified;
    }

    private function queue(bool $lock, array $legacy, array $live, array &$queued, array &$removed, array &$kept, array &$retainedMedia, \HashContext $proof): void
    {
        $references = [User::class => [], ...self::OWNERS, M\Security\SecurityEvent::class => ['user_id' => User::class], MediaAttachment::class => []];
        $entities = [];
        foreach ($references as $class => $columns) {
            $entities[(new $class)->getTable()] = $class;
        }
        $skills = (new User)->skills()->getTable();
        $entities[$skills] = $skills;
        $references[$skills] = ['user_id' => User::class];
        $mediaTypes = [];
        foreach ([M\Geography\City::class, M\JobCategories\Category::class, JobListing::class, M\CandidateProfiles\Profile::class, Company::class, User::class] as $class) {
            $mediaTypes[(new $class)->getMorphClass()] = $mediaTypes[$class] = class_basename($class);
        }
        $sources = [];
        $identities = [];
        $query = PrivateImportRecord::query();
        if ($lock) {
            $query->lockForUpdate();
        }
        foreach ($query->lazyById(100) as $record) {
            $raw = $record->encrypted_record;
            $mac = hash_hmac('sha256', $record->source."\0".$record->entity."\0".$raw, config('app.key'));
            if (! hash_equals($record->fingerprint, $mac)) {
                throw new DomainException('Private import integrity check failed.');
            }
            $entity = $record->entity;
            $kept[$entity] = ($kept[$entity] ?? 0) + 1;
            $class = $entities[$entity] ?? null;
            if (! $class) {
                continue;
            }
            $row = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            if (isset($row['id'])) {
                $identities[$record->source][$class][$row['id']] = isset($identities[$record->source][$class][$row['id']]);
            }
            if ($class === User::class && ! $this->seededAccount($row, true)
                && (! empty($row['is_admin']) || ! empty($row['admin_level']) || ! isset($legacy[$this->identity($row)]))) {
                continue;
            }
            $fields = array_keys($references[$class]);
            $fields = [...$fields, 'id', 'attachable_id', 'attachable_type', 'media_asset_id', 'slot'];
            $sources[$record->source][$class][$record->id] = array_intersect_key($row, array_flip($fields));
            hash_update($proof, $record->id.':'.$mac);
        }
        $importedJobs = $this->importedJobs($live, $lock);
        $studioAssets = M\Media\MediaAsset::query()->where('synthetic', true)->whereLike('code', 'studio-%')->pluck('id')->flip();
        foreach ($sources as $source => $records) {
            $owned = [];
            foreach ($references as $class => $columns) {
                $entity = $class === $skills ? $skills : (new $class)->getTable();
                $types = $class === MediaAttachment::class ? $this->morphs($owned) : [];
                foreach ($records[$class] ?? [] as $id => $row) {
                    if (isset($row['id']) && $identities[$source][$class][$row['id']]) {
                        continue;
                    }
                    if ($class === MediaAttachment::class) {
                        if (! isset($types[$row['attachable_type'] ?? ''][$row['attachable_id'] ?? null])) {
                            $kind = $mediaTypes[$row['attachable_type'] ?? ''] ?? 'unidentified';
                            $job = $row['attachable_id'] ?? null;
                            if ($kind !== class_basename(JobListing::class) || ! isset($importedJobs[$source][$job])
                                || isset($identities[$source][JobListing::class][$job])
                                || ($row['slot'] ?? null) !== MediaAttachment::COVER || ! $studioAssets->has($row['media_asset_id'] ?? null)) {
                                $retainedMedia[$kind] = ($retainedMedia[$kind] ?? 0) + 1;

                                continue;
                            }
                        }
                    } elseif ($class !== User::class && ! $this->belongs($row, $columns, $owned)) {
                        continue;
                    }
                    if (isset($row['id'])) {
                        $owned[$class][$row['id']] = true;
                    }
                    $queued[] = $id;
                    $removed[$entity] = ($removed[$entity] ?? 0) + 1;
                    $kept[$entity]--;
                }
            }
        }
        $kept = array_filter($kept);
    }
}
