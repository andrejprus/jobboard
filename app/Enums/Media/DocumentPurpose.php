<?php

namespace App\Enums\Media;

enum DocumentPurpose: string
{
    case JobDescription = 'job_description';
    case TestAssignment = 'test_assignment';
    case ScreeningQuestions = 'screening_questions';
    case CoverLetter = 'cover_letter';
    case ScreeningAnswers = 'screening_answers';
    case InterviewPrep = 'interview_prep';
    case InterviewInstructions = 'interview_instructions';
    case TaskBrief = 'task_brief';
    case Scorecard = 'scorecard';
    case Offer = 'offer';
    case TalentNote = 'talent_note';
    case Report = 'report';

    public const array PUBLIC_JOB = [self::JobDescription, self::TestAssignment];
}
