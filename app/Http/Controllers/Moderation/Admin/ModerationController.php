<?php

namespace App\Http\Controllers\Moderation\Admin;

use App\Actions\Moderation\DeleteReport;
use App\Actions\Moderation\FileReport;
use App\Actions\Moderation\ReviewReportedMessage;
use App\Actions\Moderation\SaveReport;
use App\Actions\Moderation\UpdateReport;
use App\Enums\Moderation\ReportStatus;
use App\Http\Requests\Administration\SensitiveAccessRequest;
use App\Http\Requests\Moderation\FileReportRequest;
use App\Http\Requests\Moderation\ManageReportRequest;
use App\Http\Requests\Moderation\SearchReportsRequest;
use App\Http\Requests\Moderation\UpdateReportRequest;
use App\Http\Resources\Moderation\Admin\ReportAdminResource;
use App\Http\Resources\Moderation\Admin\ReviewedMessageResource;
use App\Http\Resources\Moderation\ReportReceiptResource;
use App\Models\Moderation\Report;
use App\Queries\Moderation\ReportedContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class ModerationController
{
    public function index(SearchReportsRequest $request, ReportedContent $reports): AnonymousResourceCollection
    {
        return ReportAdminResource::collection(
            $reports->paginate(
                ($status = $request->validated('status')) === null ? null : ReportStatus::from($status),
                $request->pageSize(),
                $request->pageNumber(),
            )->appends($request->validated()),
        )->additional(['meta' => ['status_counts' => $reports->counts()]]);
    }

    public function store(ManageReportRequest $request, SaveReport $save, ReportedContent $reports): JsonResponse
    {
        $report = $save->run($request->user(), null, $request->validated());

        return $this->show($report, $reports)->response()->setStatusCode(201);
    }

    public function replace(ManageReportRequest $request, Report $report, SaveReport $save, ReportedContent $reports): ReportAdminResource
    {
        return $this->show($save->run($request->user(), $report, $request->validated()), $reports);
    }

    public function destroy(Report $report, DeleteReport $delete): Response
    {
        $delete->run($report);

        return response()->noContent();
    }

    public function show(Report $report, ReportedContent $reports): ReportAdminResource
    {
        [$record, $history] = $reports->detail($report);

        return (new ReportAdminResource($record))->withHistory($history);
    }

    public function update(UpdateReportRequest $request, Report $report, UpdateReport $update, ReportedContent $reports): ReportAdminResource
    {
        $update->run($request->user(), $report, $request->validated());

        return $this->show($report, $reports);
    }

    public function reviewMessage(SensitiveAccessRequest $request, Report $report, ReviewReportedMessage $review): JsonResponse
    {
        $message = $review->run($report, $request->validated('justification'));

        return (new ReviewedMessageResource($message))->response()->header('Cache-Control', 'no-store');
    }

    public function file(FileReportRequest $request, FileReport $file): JsonResponse
    {
        $report = $file->run($request->user(), $request->validated());

        return (new ReportReceiptResource($report))->response()->setStatusCode(201);
    }
}
