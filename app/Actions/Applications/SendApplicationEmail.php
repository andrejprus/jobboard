<?php

namespace App\Actions\Applications;

use App\Models\Applications\Application;
use App\Notifications\Applications\JobAppliedMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class SendApplicationEmail
{
    public function handle(Application $application, string $address): void
    {
        try {
            Mail::to($address)->send(new JobAppliedMail($application));
        } catch (Throwable $failure) {
            Log::error('Failed to send job application email: '.$failure->getMessage());
        }
    }
}
