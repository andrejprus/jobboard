<?php

namespace Database\Seeders;

use App\Enums\Identity\AdminLevel;
use App\Enums\Moderation\ReportPriority;
use App\Enums\Moderation\ReportReason;
use App\Enums\Moderation\ReportStatus;
use App\Models\Messaging\Conversation;
use App\Models\Moderation\Report;
use App\Models\Users\User;
use Database\Seeders\Support\InitialAccounts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class ModerationSeeder extends Seeder
{
    /** Use only the isolated hiring scenario. Never attach a complaint to imported records. */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        DB::transaction(function (): void {
            $candidate = InitialAccounts::existing('hiring-candidate@jobboard.test');
            $employer = InitialAccounts::existing('hiring-employer@jobboard.test');
            $reviewer = User::query()->where('is_admin', true)->where('admin_level', AdminLevel::Owner)
                ->whereNull('blocked_at')->whereNull('account_deleted_at')->orderBy('id')->first();
            if (! $reviewer || ! $candidate?->isSeeker() || ! $employer?->isEmployer()) {
                return;
            }

            $company = InitialAccounts::companies()->where('user_id', $employer->id)->first();
            $job = $company?->jobs()->where('title', 'Platform engineer')->first();
            $conversation = Conversation::query()->where('employer_id', $employer->id)->where('seeker_id', $candidate->id)->first();
            $message = $conversation?->messages()->where('sender_id', $employer->id)->oldest('id')->first();
            $examples = [
                [$job, ReportReason::Misleading, 'Patikrinkite darbo vietos ir nuotolinio darbo aprašymą.', null],
                [$company, ReportReason::Duplicate, 'Įmonės pavadinimas kataloge kartojasi.', 'Įrašai patikrinti ir susieti.'],
                [$candidate, ReportReason::Discrimination, 'Prašome patikrinti profilio aprašo formuluotę.', 'Pažeidimo nenustatyta.'],
                [$message, ReportReason::Spam, 'Pakartotinai gautas tas pats kvietimas į pokalbį.', null],
                [$job, ReportReason::Scam, 'Prašoma patikrinti atrankos sąlygas.', 'Darbdavys patikslino atrankos sąlygas.'],
                [$company, ReportReason::Inappropriate, 'Prašome įvertinti pristatymo teksto tinkamumą.', 'Pristatymo tekstas atitinka taisykles.'],
                [$candidate, ReportReason::Other, 'Prašome peržiūrėti profilio duomenis.', null],
            ];
            $priorities = ReportPriority::cases();
            foreach ($examples as $index => [$target, $reason, $details, $note]) {
                if (! $target) {
                    continue;
                }
                $reporter = $target instanceof User ? $employer : $candidate;
                $report = Report::query()->firstOrNew([
                    'reporter_id' => $reporter->id, 'reportable_type' => $target->getMorphClass(),
                    'reportable_id' => $target->getKey(), 'reason' => $reason->value,
                ]);
                if ($report->exists) {
                    continue;
                }
                $status = [ReportStatus::Open, ReportStatus::Resolved, ReportStatus::Dismissed][$index % 3];
                $report->forceFill([
                    'details' => $details, 'status' => $status, 'resolution_note' => $note,
                    'resolved_at' => $note ? now() : null, 'resolved_by' => $note ? $reviewer->id : null,
                ])->save();
                $report->assignment()->create(['priority' => $priorities[$index % count($priorities)]->value, 'assignee_id' => $reviewer->id]);
            }
        }, 3);
    }
}
