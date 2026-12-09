<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\JobAppliedMail;
use App\Models\JobListing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ApplicationController extends Controller
{
    /**
     * The employer's jobs, each with its applications and the applicants.
     */
    public function employerIndex(Request $request): JsonResponse
    {
        $company = $request->user()->company;

        if (! $company) {
            return response()->json([
                'message' => 'User does not have a company profile.',
            ], 403);
        }

        $jobs = $company->jobs()
            ->with(['applications' => fn ($q) => $q->with('user')->latest()->orderByDesc('id')])
            ->latest()
            ->orderByDesc('id')
            ->get();

        return response()->json($jobs);
    }

    /**
     * The seeker's own applications, newest first, with the job and its company.
     */
    public function seekerIndex(Request $request): JsonResponse
    {
        $applications = $request->user()->applications()
            ->with(['job.company'])
            ->latest()
            ->orderByDesc('id')
            ->get();

        return response()->json($applications);
    }

    /**
     * A seeker applies to an open job once, with a resume; the employer is emailed.
     */
    public function store(Request $request, string $id): JsonResponse
    {
        $job = JobListing::with('company.user')->findOrFail($id);
        $user = $request->user();

        if ($job->status !== 'active') {
            return response()->json(['message' => 'This job is no longer accepting applications.'], 422);
        }

        if ($user->applications()->where('job_id', $job->id)->exists()) {
            return response()->json(['message' => 'You have already applied for this job.'], 409);
        }

        $validated = $request->validate([
            'resume' => 'required|file|mimes:pdf,doc,docx|max:2048',
            'cover_letter' => 'nullable|string|max:10000',
        ]);

        $application = $user->applications()->create([
            'job_id' => $job->id,
            'resume_path' => $request->file('resume')->store('resumes', 'public'),
            'cover_letter' => $validated['cover_letter'] ?? null,
            'status' => 'pending',
        ]);

        $employer = $job->company->user;
        if ($employer?->email) {
            try {
                Mail::to($employer->email)->send(new JobAppliedMail($application));
            } catch (Throwable $e) {
                Log::error('Failed to send job application email: '.$e->getMessage());
            }
        }

        return response()->json([
            'message' => 'Application submitted successfully!',
            'application' => $application,
        ], 201);
    }
}
