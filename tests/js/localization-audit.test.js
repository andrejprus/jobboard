// @vitest-environment node
import { spawnSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

const cli = fileURLToPath(new URL('../../tools/localization/audit.mjs', import.meta.url));
const locales = ['de', 'en', 'es', 'et', 'fr', 'it', 'lt', 'lv', 'pl', 'pt', 'ru', 'uk'];
let fixture;

function write(file, contents) {
    writeFileSync(join(fixture, file), contents);
}

function run(...args) {
    return spawnSync(process.execPath, [cli, '--root', fixture, ...args], { encoding: 'utf8' });
}

beforeEach(() => {
    fixture = mkdtempSync(join(tmpdir(), 'jobboard-locale-audit-'));
    mkdirSync(join(fixture, 'resources/js/localization/locales'), { recursive: true });
    for (const locale of locales) {
        write(`resources/js/localization/locales/${locale}.json`, JSON.stringify({
            'jobs.greeting': locale === 'en' ? 'Welcome, {name}' : `[${locale}] {name}`,
            'offers.status.accepted': locale === 'en' ? 'Accepted' : `[${locale}] accepted`,
            'jobs.retired': locale === 'en' ? 'Historic vacancy' : `[${locale}] historic`,
        }));
    }
    write('resources/js/Card.vue', '<template><p>{{ $t(\'jobs.greeting\', { name }) }}</p></template>');
});

afterEach(() => rmSync(fixture, { recursive: true, force: true }));

describe('localization audit CLI', () => {
    it('writes safe reproducible key locations for PHP and Vue and detects stale usage metadata', { timeout: 15000 }, () => {
        mkdirSync(join(fixture, 'lang/en'), { recursive: true });
        mkdirSync(join(fixture, 'app'), { recursive: true });
        write('lang/en/jobs.php', '<?php return ["applied" => "Application received", "prompt" => ["search" => ["label" => "Search", "hint" => "Enter a role"]]];');
        const phpCalls = [
            '__("jobs.applied");',
            '__("jobs.prompt.".$name.".label");',
            '__("demo-package::messages.greeting");',
        ].join('\n');
        write('app/Receipt.php', `<?php\n${phpCalls}\n`);
        write('resources/js/Card.vue', [
            '<script setup>',
            'const label = (state) => language.text(`offers.status.${state}`);',
            '</script>',
            '<template><p>{{ $t("jobs.greeting", { name }) }}</p></template>',
        ].join('\n'));

        const generated = run('--php', '--write-usage');
        expect(generated.status, generated.stderr).toBe(0);
        const registry = JSON.parse(readFileSync(join(fixture, 'resources/localization/translation-usage.json'), 'utf8'));
        expect(registry.schema).toBe(1);
        expect(registry.references).toMatchObject({
            'jobs.applied': [{ file: 'app/Receipt.php', line: 2, kind: 'static' }],
            'jobs.greeting': [{ file: 'resources/js/Card.vue', line: 4, kind: 'static' }],
            'offers.status.accepted': [{ file: 'resources/js/Card.vue', line: 2, kind: 'dynamic' }],
            'jobs.prompt.search.label': [{ file: 'app/Receipt.php', line: 3, kind: 'dynamic' }],
            'demo-package::messages.greeting': [{ file: 'app/Receipt.php', line: 4, kind: 'static' }],
        });
        expect(registry.references).not.toHaveProperty('jobs.retired');
        expect(registry.references).not.toHaveProperty('jobs.prompt.search.hint');
        expect(JSON.stringify(registry)).not.toContain(fixture);
        expect(run('--php', '--check-usage').status).toBe(0);
        write('app/Receipt.php', `<?php\n\n${phpCalls}\n`);
        const stale = run('--php', '--check-usage');
        expect(stale.status).toBe(1);
        expect(stale.stderr).toContain('stale-usage-registry');
    });
    it('passes a consistent catalog and permits reordering named parameters', () => {
        const en = { 'jobs.greeting': 'Dear {first} {last}', 'jobs.retired': 'Old vacancy' };
        const other = { 'jobs.greeting': '{last}, {first}', 'jobs.retired': 'Vacancy archive' };
        for (const locale of locales) {
            write(`resources/js/localization/locales/${locale}.json`, JSON.stringify(locale === 'en' ? en : other));
        }

        const result = run();

        expect(result.status, result.stderr).toBe(0);
        expect(result.stdout).toContain('LOCALIZATION VERIFIED');
    });

    it('fails for duplicates, missing and unknown keys, and incompatible placeholders', () => {
        write('resources/js/localization/locales/ru.json', '{"jobs.greeting":"{name}","jobs.greeting":"{surname}","jobs.typo":"Text"}');
        const result = run('--report');

        expect(result.status).toBe(1);
        const { errors } = JSON.parse(result.stdout);
        expect(errors).toEqual(expect.arrayContaining([
            expect.objectContaining({ code: 'duplicate-key', key: 'jobs.greeting' }),
            expect.objectContaining({ code: 'parameter-mismatch', key: 'jobs.greeting' }),
            expect.objectContaining({ code: 'missing-key', key: 'jobs.retired' }),
            expect.objectContaining({ code: 'unknown-key', key: 'jobs.typo' }),
        ]));
    });

    it('audits static Vue calls and dynamic patterns without treating those patterns as unused', () => {
        write('resources/js/Card.vue', [
            '<script setup>',
            'const label = (state) => language.text(`offers.status.${state}`);',
            'const details = (state, text) => text("offers.status." + state);',
            'const greeting = t("jobs.greeting", { name });',
            '</script>',
            '<template><button aria-label="Load more">{{ label(state) }}</button>',
            '<StateBlock message="Loading your applications" hint="Allow a moment" />',
            '<p>{{ $t("jobs.mispelled") }}</p>{{ visible ? "Load vacancies" : "" }}</template>',
        ].join('\n'));
        const result = run('--report');

        expect(result.status).toBe(1);
        const { errors, findings } = JSON.parse(result.stdout);
        expect(errors).toEqual(expect.arrayContaining([
            expect.objectContaining({ code: 'unknown-reference', key: 'jobs.mispelled' }),
            expect.objectContaining({ code: 'display-literal', value: 'Load more' }),
            expect.objectContaining({ code: 'display-literal', value: 'Load vacancies' }),
            expect.objectContaining({ code: 'display-literal', value: 'Loading your applications' }),
            expect.objectContaining({ code: 'display-literal', value: 'Allow a moment' }),
        ]));
        expect(findings).toEqual(expect.arrayContaining([
            expect.objectContaining({ code: 'dynamic-reference', pattern: 'offers.status.*' }),
            expect.objectContaining({ code: 'unused-candidate', key: 'jobs.retired' }),
        ]));
        expect(findings.filter(({ code, pattern }) => code === 'dynamic-reference' && pattern === 'offers.status.*')).toHaveLength(2);
        expect(findings).not.toContainEqual(expect.objectContaining({ code: 'unused-candidate', key: 'offers.status.accepted' }));
        expect(findings).not.toContainEqual(expect.objectContaining({ code: 'unused-candidate', key: 'jobs.greeting' }));
    });

    it('rejects fallback and descriptor text from client application code', () => {
        write('resources/js/Card.vue', '<template><p>{{ [ready ? "In review" : label].filter(Boolean).join(" · ") }}</p></template>');
        write('resources/js/control.js', [
            'const headings = [{ label: "Browse job vacancies" }];',
            'const label = () => language.text("jobs.greeting", "Untranslated fallback");',
            'const failure = new Error("Could not load vacancies");',
        ].join('\n'));
        const result = run('--report');

        expect(result.status).toBe(1);
        expect(JSON.parse(result.stdout).errors).toEqual(expect.arrayContaining([
            expect.objectContaining({ code: 'display-literal', value: 'Browse job vacancies' }),
            expect.objectContaining({ code: 'display-literal', value: 'Untranslated fallback' }),
            expect.objectContaining({ code: 'display-literal', value: 'Could not load vacancies' }),
            expect.objectContaining({ code: 'display-literal', value: 'In review' }),
        ]));
    });

    it('rejects console help, response copy and configuration prose while accepting Blade expressions', () => {
        for (const dir of ['app/Console', 'app/Http', 'config', 'resources/views']) mkdirSync(join(fixture, dir), { recursive: true });
        write('app/Console/Probe.php', `<?php
            class ProbeCommand {
                protected $signature = 'probe {--check : Check all labels}';
                protected $description = 'Check registry labels';
                public function handle() { $this->info("Missing translation: " . $key); }
            }
        `);
        write('app/Http/Probe.php', '<?php return response()->json(["message" => "Application received", "code" => "application_received"]);');
        write('config/enum-translations.php', '<?php return ["technical" => [Probe::class => "Machine values for the registry."]];');
        write('resources/views/probe.blade.php', '@foreach (($values ?? []) as $code => $value) <a href="{{ $value }}">{{ $code }}</a> @endforeach');
        const result = run('--php', '--report');

        expect(result.status).toBe(1);
        const errors = JSON.parse(result.stdout).errors.filter(({ code }) => code === 'display-literal');
        expect(errors.map(({ value }) => value)).toEqual(expect.arrayContaining([
            'Check all labels', 'Check registry labels', 'Missing translation:', 'Application received', 'Machine values for the registry.',
        ]));
        expect(errors).not.toContainEqual(expect.objectContaining({ file: 'resources/views/probe.blade.php' }));
    });

    it('rejects untranslated rule failures, validation exceptions and notification action labels', () => {
        mkdirSync(join(fixture, 'app/Rules'), { recursive: true });
        write('app/Rules/Probe.php', `<?php
            $fail('Choose a supported country');
            $fail('validation.required')->translate();
            ValidationException::withMessages(['email' => ['This address cannot be used']]);
            $mail->action('Review the application', $url);
            $story->action('development-event');
        `);
        const result = run('--php', '--report');

        expect(result.status).toBe(1);
        expect(JSON.parse(result.stdout).errors.map(({ value }) => value)).toEqual(expect.arrayContaining([
            'Choose a supported country', 'This address cannot be used', 'Review the application',
        ]));
    });

    it('surfaces unchanged user-facing copy while allowing technical identifiers', () => {
        const messages = { 'common.hello': 'Welcome to JobBoard', 'common.format': 'PDF' };
        for (const locale of locales) {
            write(`resources/js/localization/locales/${locale}.json`, JSON.stringify(messages));
        }
        write('resources/js/Card.vue', '<template><p>{{ $t("common.hello") }} {{ $t("common.format") }}</p></template>');
        const result = run('--report');

        expect(result.status, result.stderr).toBe(0);
        const { findings } = JSON.parse(result.stdout);
        expect(findings).toContainEqual(expect.objectContaining({ code: 'unchanged-copy', key: 'common.hello', locale: 'ru' }));
        expect(findings).not.toContainEqual(expect.objectContaining({ code: 'unchanged-copy', key: 'common.format' }));
    });

    it('finds English command fragments and unexpected writing systems in partially translated text', () => {
        const catalog = {
            'candidate.edit': 'Edit profile', 'candidate.hint': 'Check your application',
            'candidate.status': 'Application in progress', 'candidate.help': 'Edit {edit} at https://example.com/edit',
            'candidate.graph': 'Open Graph with AND NOT operators',
        };
        for (const locale of locales) write(`resources/js/localization/locales/${locale}.json`, JSON.stringify(catalog));
        write('resources/js/localization/locales/lt.json', JSON.stringify({
            'candidate.edit': 'Edit profilis', 'candidate.hint': 'Patikrinkite your application',
            'candidate.status': 'Заявка на рассмотрении', 'candidate.help': 'Redaguoti {edit} · https://example.com/edit',
            'candidate.graph': 'Open Graph ir operatoriai AND NOT',
        }));
        write('resources/js/Card.vue', '<template><p>{{ $t("candidate.edit") }}</p></template>');
        const result = run('--report');
        expect(result.status, result.stderr).toBe(0);
        const { findings } = JSON.parse(result.stdout);
        const suspect = findings.filter(({ locale }) => locale === 'lt');
        expect(suspect).toEqual(expect.arrayContaining([
            expect.objectContaining({ code: 'retained-action-word', key: 'candidate.edit', fragment: 'edit' }),
            expect.objectContaining({ code: 'retained-source-phrase', key: 'candidate.hint', fragment: 'your application' }),
            expect.objectContaining({ code: 'unexpected-script', key: 'candidate.status' }),
        ]));
        expect(suspect.some(({ key }) => ['candidate.help', 'candidate.graph'].includes(key))).toBe(false);
    });

    it('rejects source-language sentences passed to the translation function', () => {
        write('resources/js/Card.vue', '<template><p>{{ $t("Welcome to the board") }}</p></template>');
        const result = run('--report');

        expect(result.status).toBe(1);
        const { errors } = JSON.parse(result.stdout);
        expect(errors).toEqual([
            expect.objectContaining({ code: 'literal-key', value: 'Welcome to the board' }),
        ]);
    });
});
