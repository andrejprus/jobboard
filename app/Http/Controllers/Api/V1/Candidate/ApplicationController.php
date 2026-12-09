<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Actions\Recruitment\ManageRecruitmentOffer;
use App\Http\Resources\Candidate\ApplicationResource;
use App\Models\Candidate\ResumeVersion;
use App\Models\Conversation;
use App\Support\Candidates\Applications;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ApplicationController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $page = $request->user()->applications()->with('job.company')->latest()->orderByDesc('id')->paginate(20);
        self::prepare($page->getCollection());

        return ApplicationResource::collection($page);
    }

    public function withdraw(Request $request, ManageRecruitmentOffer $offers, int $id): ApplicationResource
    {
        $application = DB::transaction(function () use ($request, $offers, $id) {
            $application = $request->user()->applications()->with('job.company')->lockForUpdate()->findOrFail($id);
            self::prepare(new Collection([$application]));
            if ($application->withdrawn_at) {
                return $application;
            }

            abort_unless(Applications::canWithdraw(Applications::publicStatus($application)), 409, 'This application can no longer be withdrawn.');
            $application->forceFill(['withdrawn_at' => now()])->save();
            $offers->withdrawWithApplication($application);
            self::prepare(new Collection([$application]));

            return $application;
        }, attempts: 3);

        return new ApplicationResource($application);
    }

    public static function prepare(Collection $applications): void
    {
        Applications::attachHistory($applications);
        $conversations = Conversation::query()
            ->whereIn('seeker_id', $applications->pluck('user_id')->unique())
            ->whereIn('job_listing_id', $applications->pluck('job_id')->unique())
            ->with('employer:id,name')->latest('updated_at')->get()
            ->groupBy(fn (Conversation $thread) => $thread->seeker_id.':'.$thread->job_listing_id);
        $versions = ResumeVersion::query()->whereKey($applications->pluck('resume_version_id')->filter()->unique()->values()->all())->get()->keyBy('id');

        foreach ($applications as $application) {
            $application->setRelation('sent_version', $versions->get($application->resume_version_id));
            $application->setRelation('participant_conversations', $conversations->get($application->user_id.':'.$application->job_id, collect()));
        }
    }
}
