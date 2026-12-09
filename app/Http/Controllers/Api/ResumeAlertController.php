<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ResumeAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ResumeAlertController extends Controller
{
    /**
     * The employer's saved resume alerts, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json($request->user()->resumeAlerts()->latest()->latest('id')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'keywords' => 'nullable|string|max:255',
            'search_criteria' => 'nullable|array',
        ]);

        $alert = $request->user()->resumeAlerts()->create($validated);

        return response()->json($alert, 201);
    }

    public function destroy(Request $request, ResumeAlert $resumeAlert): JsonResponse|Response
    {
        if ((int) $resumeAlert->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => 'You can only delete your own alerts.'], 403);
        }

        $resumeAlert->delete();

        return response()->noContent();
    }
}
