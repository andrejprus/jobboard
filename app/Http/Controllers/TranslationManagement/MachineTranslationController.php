<?php

namespace App\Http\Controllers\TranslationManagement;

use App\Actions\TranslationManagement\ManageMachineTranslation;
use App\Actions\TranslationManagement\PlanMachineTranslation;
use App\Actions\TranslationManagement\ProcessMachineTranslation;
use App\Enums\TranslationManagement\TranslationProvider;
use App\Http\Requests\TranslationManagement\ListMachineTranslationRequest;
use App\Http\Requests\TranslationManagement\PlanMachineTranslationRequest;
use App\Http\Resources\Support\CompactPageCollection;
use App\Http\Resources\TranslationManagement\MachineTranslationProviderResource;
use App\Http\Resources\TranslationManagement\MachineTranslationTaskResource;
use App\Models\TranslationManagement\TranslationTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MachineTranslationController
{
    public function providers(): JsonResponse
    {
        return MachineTranslationProviderResource::collection(TranslationProvider::cases())
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function index(ListMachineTranslationRequest $request, ManageMachineTranslation $action): JsonResponse
    {
        $tasks = $action->page($request->user(), $request->validated('locale'), $request->pageNumber());

        return (new CompactPageCollection($tasks, MachineTranslationTaskResource::class))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function preview(PlanMachineTranslationRequest $request, PlanMachineTranslation $action): JsonResponse
    {
        return $this->respond($action->handle($request->user(), $request->payload()), 201);
    }

    public function show(Request $request, int $task, ManageMachineTranslation $action): JsonResponse
    {
        return $this->respond($action->task($request->user(), $task));
    }

    public function confirm(Request $request, int $task, ManageMachineTranslation $action): JsonResponse
    {
        return $this->respond($action->confirm($request->user(), $task));
    }

    public function process(Request $request, int $task, ProcessMachineTranslation $action): JsonResponse
    {
        return $this->respond($action->handle($request->user(), $task));
    }

    public function pause(Request $request, int $task, ManageMachineTranslation $action): JsonResponse
    {
        return $this->respond($action->pause($request->user(), $task));
    }

    public function resume(Request $request, int $task, ManageMachineTranslation $action): JsonResponse
    {
        return $this->respond($action->resume($request->user(), $task));
    }

    public function retry(Request $request, int $task, ManageMachineTranslation $action): JsonResponse
    {
        return $this->respond($action->retry($request->user(), $task));
    }

    private function respond(TranslationTask $task, int $status = 200): JsonResponse
    {
        return (new MachineTranslationTaskResource($task))->response()
            ->setStatusCode($status)->header('Cache-Control', 'private, no-store');
    }
}
