import { TranslationExchangeFormat } from '@/generated/enums';

export const jsonFormat = 'json';
export const workspaceFormats = [jsonFormat, ...Object.values(TranslationExchangeFormat)] as const;
export type WorkspaceFormat = (typeof workspaceFormats)[number];

export const formatOptions = workspaceFormats.map((value) => ({ value, label: value.toUpperCase() }));
export const fileTypes: Record<WorkspaceFormat, string> = {
    [jsonFormat]: '.json,application/json',
    [TranslationExchangeFormat.Csv]: '.csv,text/csv',
    [TranslationExchangeFormat.Xliff]: '.xliff,.xlf,application/xliff+xml',
    [TranslationExchangeFormat.Zip]: '.zip,application/zip,application/x-zip-compressed',
    [TranslationExchangeFormat.Xlsx]: '.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
};

export function availableFormat(value: unknown): value is WorkspaceFormat {
    return typeof value === 'string' && workspaceFormats.some((format) => format === value);
}
