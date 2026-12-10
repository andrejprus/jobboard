export function formatScreeningAnswer(answer: unknown): string {
    if (answer === null || answer === undefined) return 'No answer provided';
    if (typeof answer === 'boolean') return answer ? 'Yes' : 'No';
    return Array.isArray(answer) ? answer.join(', ') : String(answer);
}
