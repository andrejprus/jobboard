<?php

namespace App\Enums\Reports;

enum RecruitmentMetric: string
{
    case ActiveJobs = 'active_jobs';
    case Jobs = 'jobs';
    case Views = 'views';
    case Saves = 'saves';
    case Applications = 'applications';
    case NewApplications = 'new_applications';
    case Candidates = 'candidates';
    case Interviews = 'interviews';
    case Offers = 'offers';
    case AcceptedOffers = 'accepted_offers';
    case Hires = 'hires';
    case Rejections = 'rejections';
    case TimeToHireDays = 'time_to_hire_days';
    case TimeToFillDays = 'time_to_fill_days';
    case ResponseHours = 'response_hours';
    case ApplicationResponseRate = 'application_response_rate';
    case ApplicationConversionRate = 'application_conversion_rate';
    case InterviewConversionRate = 'interview_conversion_rate';
    case OfferAcceptanceRate = 'offer_acceptance_rate';
    case HireConversionRate = 'hire_conversion_rate';
}
