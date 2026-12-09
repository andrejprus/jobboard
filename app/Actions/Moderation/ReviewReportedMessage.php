<?php

namespace App\Actions\Moderation;

use App\Models\Messaging\Message;
use App\Models\Moderation\Report;
use App\Services\Audit\AuditLogger;

final readonly class ReviewReportedMessage
{
    public function __construct(private AuditLogger $audit) {}

    public function run(Report $report, string $justification): Message
    {
        abort_unless($report->reportable_type === (new Message)->getMorphClass(), 404);

        $message = Message::query()->findOrFail($report->reportable_id);
        $this->audit->recordSensitive('report.message_reviewed', $report, $justification, ['message_id' => $message->id]);

        return $message;
    }
}
