export function formatScreeningAnswer(answer: unknown, text: (key: string) => string): string {
    if (answer === null || answer === undefined) return text('applications.screening.noAnswer');
    if (typeof answer === 'boolean') return text(answer ? 'jobs.ui.yes' : 'jobs.ui.no');
    return Array.isArray(answer) ? answer.join(', ') : String(answer);
}
