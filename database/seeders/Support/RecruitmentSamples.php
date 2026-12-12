<?php

namespace Database\Seeders\Support;

use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Media\DocumentPurpose;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Media\Recruitment\DocumentContent;
use App\Services\Reports\ReportFile;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

final class RecruitmentSamples
{
    private const MARK = 'DEMONSTRATION SAMPLE';

    /** @return array<array-key,mixed> */
    public static function relations(): array
    {
        return [
            'company.user', 'category.referenceEntry',
            'jobFormDetails.profession' => static fn ($entries) => $entries->where('active', true)
                ->withoutInactiveAncestors()->with('parent.parent')
                ->withExists(['sourceRecords as lpk' => static fn (Builder $sources) => $sources->where('source', LpkDataset::SOURCE)]),
        ];
    }

    /** @return array{string,string} */
    public static function occupation(JobListing $job): array
    {
        $profession = $job->jobFormDetails?->profession;
        $category = $profession?->parent?->kind === ReferenceKind::Categories->value
            ? $profession->parent : ($profession->parent->parent ?? $job->category?->referenceEntry);
        $categoryName = $category ? ReferenceCatalog::label($category, 'en') : $job->category?->name;
        $label = $profession ? ReferenceCatalog::label($profession, 'en') : $job->title;
        if ($profession?->getAttribute('lpk')) {
            $label .= ' · LPK '.$profession->code;
        }

        return [implode(' / ', array_filter([$categoryName, $label])), $category->code ?? $job->category->slug ?? ''];
    }

    public static function document(DocumentPurpose $purpose, JobListing $job, Model $record, string $key): DocumentContent
    {
        [$occupation, $category] = self::occupation($job);
        $exercise = self::exercise($category);
        [$title, $sections] = match ($purpose) {
            DocumentPurpose::JobDescription => ['Job description', [
                'The role' => 'Join the team at '.$job->company->name.' as '.$job->title.'. Your work will include planning a short assignment, checking the result with a colleague and documenting the handover.',
                'Example of the work' => $exercise,
                'What to bring' => 'Prepare a short example from your own work or studies. Explain your contribution, an obstacle you encountered and how you checked the outcome.',
            ]],
            DocumentPurpose::TestAssignment => ['Practical assignment', [
                'Scenario' => $exercise,
                'Deliverable' => 'Spend up to 30 minutes on a one-page plan. Describe your assumptions, two practical steps and one check that would tell you whether the plan worked. Use fictional information only.',
                'Review criteria' => 'The team will consider how clearly you explain the problem, how you set priorities and how your proposed check relates to the outcome.',
            ]],
            DocumentPurpose::ScreeningQuestions => ['Screening questions', [
                '1. Experience' => 'Tell us about a similar project or learning exercise. Which part were you responsible for?',
                '2. Decision making' => $exercise.' What information would you ask for before starting?',
                '3. Verification' => 'How would you know the result was ready for another person to use? Give one example.',
            ]],
            DocumentPurpose::CoverLetter => ['Cover letter', [
                'Dear hiring team,' => 'I am applying for the '.$job->title.' role at '.$job->company->name.'. I enjoy turning an initial request into a clear plan and working with colleagues to test the result.',
                'What I can contribute' => 'On a recent training project I wrote a handover checklist and asked a teammate to follow it independently. Their feedback helped me catch two missing steps before the final review.',
                'Next steps' => 'I would welcome a conversation about your priorities for the first month and how I could contribute to the team. Thank you for considering my application.',
            ]],
            DocumentPurpose::ScreeningAnswers => ['Screening answers', [
                '1. Experience' => 'I coordinated the final review of a training project and prepared the handover notes. My teammate tested the instructions independently.',
                '2. Decision making' => 'I would ask who will use the result, which deadline is fixed and what would make the work unacceptable. I would then agree on a small example with the reviewer.',
                '3. Verification' => 'I would compare the example with the agreed requirements and ask a colleague to repeat the process without additional instructions.',
            ]],
            DocumentPurpose::InterviewPrep => ['Interview preparation', [
                'Internal agenda' => 'Allow five minutes for introductions, fifteen for a work example and ten for questions from the candidate. Confirm the next step before closing.',
                'Discussion exercise' => $exercise,
                'Capture evidence' => 'Record observable details about the approach and the checks described. Use the same questions and evaluation criteria for each applicant.',
            ]],
            DocumentPurpose::InterviewInstructions => ['Interview instructions', [
                'Appointment' => $record->getAttribute('starts_at')->copy()->utc()->format('d M Y, H:i').' UTC. Check the invitation in your account for the meeting details and any changes.',
                'How to prepare' => 'Bring an example of a task you completed and explain what you would change on a second attempt. Please remove any confidential information.',
                'During the meeting' => 'We will discuss your experience and leave time for your questions. Use the invitation in your account if you need to request another time.',
            ]],
            DocumentPurpose::TaskBrief => ['Recruitment task', [
                'Task' => $record->getAttribute('title'),
                'Steps' => 'Compare the submitted example with the published exercise. Note one clear strength and one question for the next discussion. Keep the notes within the hiring team.',
                'Completion' => 'Record the outcome on the evaluation form and mark this task complete after the reviewer has confirmed the next step.',
            ]],
            DocumentPurpose::Scorecard => ['Evaluation scorecard', [
                'Planning · 4 out of 5' => 'The proposed plan identified a reviewer, defined the first two steps and explained the deadline. The dependency on the initial handover needs clarification.',
                'Verification · 3 out of 5' => 'The response described a useful independent check. Ask what would happen if the reviewer could not reproduce the result.',
                'Recommendation' => 'Continue with a short discussion about the review process. This sample assessment does not represent a hiring decision.',
            ]],
            DocumentPurpose::Offer => ['Sample job offer', [
                'Position' => $record->getAttribute('title').' at '.$job->company->name.'. This fictional example is for reviewing the offer workflow only.',
                'Review period' => 'The example offer has a response deadline of '.$record->getAttribute('expires_on').'. The hiring team would confirm the start date, work schedule and compensation in the final terms.',
                'Response' => 'Review the current offer and its status in your account. This example creates no employment commitment and requires no signature.',
            ]],
            DocumentPurpose::TalentNote => ['Talent pool follow-up', [
                'Purpose' => 'Consider a future conversation about roles in the same occupation. Review the current availability and permissions before arranging contact.',
                'Follow-up' => 'Discuss experience with independent review and handover. Keep any new notes on the authorised company record.',
                'Review date' => 'This entry is scheduled for removal by '.$record->getAttribute('retain_until')->format('d M Y').'. Do not retain a separate copy of the application.',
            ]],
            DocumentPurpose::Report => throw new RuntimeException('Use the report renderer for aggregate recruitment data.'),
        };
        $pdf = self::pdf($title, $job->title, $occupation, $sections);

        return new DocumentContent($purpose, self::MARK.' · '.$title, $pdf, sampleKey: $key);
    }

    /** @param array<string,int> $totals */
    public static function report(Company $company, array $totals, string $mime, string $key): DocumentContent
    {
        $rows = [['Document', self::MARK], ['Metric', 'Total']];
        foreach ($totals as $field => $count) {
            $rows[] = [$field, $count];
        }

        $bytes = match ($mime) {
            DocumentContent::XLSX => self::spreadsheet($rows),
            DocumentContent::CSV => self::csv($rows),
            DocumentContent::JSON => json_encode(['document' => self::MARK, 'totals' => $totals], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
            DocumentContent::PDF => self::pdf('Recruitment report', $company->name, 'Demonstration vacancies and applications',
                ['Hiring activity' => implode("\n", array_map(static fn ($metric, $value) => $metric.' — '.$value, array_keys($totals), $totals)),
                    'Scope' => 'Applications count only demonstration candidates with an active submission. Interview and offer totals count the records linked to those applications.']),
            default => throw new RuntimeException('Unsupported demonstration report format.'),
        };

        return new DocumentContent(DocumentPurpose::Report, self::MARK.' · Recruitment report · '.strtoupper(DocumentContent::EXTENSIONS[$mime]), $bytes, $mime, $key);
    }

    private static function exercise(string $category): string
    {
        return match ($category) {
            'technology', 'telecom' => 'A team needs to track requests and notify colleagues when the status changes. Sketch the workflow and describe how you would test a missed notification.',
            'design', 'media', 'marketing', 'culture' => 'A visitor struggles to find the start time on a community event notice. Propose a clearer layout and a way to test it with readers.',
            'finance', 'office', 'management', 'hr', 'law', 'public' => 'Two fictional monthly summaries show different totals. Plan how you would check the figures, explain the difference and record a correction.',
            'transport', 'supply', 'travel', 'air_sea' => 'A delivery has been delayed by one day. Propose a revised schedule and explain how you would update everyone affected.',
            'medical', 'care', 'support', 'education', 'sport' => 'A new participant is unsure how to prepare for a first appointment. Draft an accessible welcome checklist and propose a way to gather feedback.',
            'sales', 'service', 'horeca', 'beauty', 'food', 'cleaning' => 'A customer needs to change an existing booking at short notice. Show how you would agree an alternative and confirm the revised details.',
            'architecture', 'construction', 'property', 'engineering', 'industrial', 'metal', 'power', 'auto', 'craft', 'fashion' => 'A project specification changed after the first review. Explain how you would compare the revisions and communicate the change to the next team.',
            'agriculture', 'environment', 'mining', 'science', 'animals' => 'Two teams recorded observations using different units. Plan a review that makes the results comparable and preserves the original measurements.',
            default => 'A colleague is taking over an unfinished assignment. Prepare a handover plan highlighting the priority, the remaining work and one way to check completion.',
        };
    }

    /** @param array<string,string> $sections */
    private static function pdf(string $title, string $role, string $occupation, array $sections): string
    {
        $renderer = new Dompdf(new Options(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false,
            'isJavascriptEnabled' => false, 'isPhpEnabled' => false]));
        $renderer->setPaper('A4');
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>'.self::MARK.' · '.e($title).'</title>'
            .'<style>@page{margin:46pt 50pt}body{font-family:"DejaVu Sans";font-size:11pt;color:#233249;line-height:1.55}'
            .'header{border-top:5pt solid #164e63;padding-top:14pt;color:#155e75;font-size:10pt;font-weight:bold;letter-spacing:1pt}'
            .'h1{font-size:22pt;margin:16pt 0 2pt}h2{font-size:13pt;margin:17pt 0 3pt;color:#164e63}p{margin:0 0 6pt;overflow-wrap:break-word}'
            .'small{color:#485973;font-size:10pt}section{page-break-inside:avoid}footer{margin-top:24pt;padding-top:10pt;border-top:1pt solid #bdc9d5;font-size:9pt;color:#485973}</style></head>'
            .'<body><header>'.self::MARK.'</header><h1>'.e($title).'</h1><p><strong>'.e($role).'</strong><br><small>'.e($occupation).'</small></p>';
        foreach ($sections as $heading => $body) {
            $html .= '<section><h2>'.e($heading).'</h2><p>'.nl2br(e($body)).'</p></section>';
        }
        $renderer->loadHtml($html.'<footer>JobBoard · Fictional example for testing the recruitment process.</footer></body></html>', 'UTF-8');
        $renderer->render();

        return $renderer->output();
    }

    private static function spreadsheet(array $rows): string
    {
        ob_start();
        try {
            ReportFile::spreadsheet($rows, 'Hiring report', 'en');

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private static function csv(array $rows): string
    {
        $stream = fopen('php://temp', 'w+b') ?: throw new RuntimeException('Unable to allocate a demonstration CSV.');
        try {
            foreach ($rows as $row) {
                fputcsv($stream, $row, escape: '', eol: "\r\n");
            }
            rewind($stream);

            return stream_get_contents($stream) ?: throw new RuntimeException('Unable to generate a demonstration CSV.');
        } finally {
            fclose($stream);
        }
    }
}
