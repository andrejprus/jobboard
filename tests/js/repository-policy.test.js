// @vitest-environment node
import { expect, it } from 'vitest';
import { forbiddenPackages, forbiddenPath } from '../../tools/execution/repository-policy.mjs';

it('recognizes forbidden project paths without conflating editorial stories and local checks', () => {
    for (const path of ['.github/workflows/check.yml', '.github/actions/test/action.yaml', 'ui/.storybook', 'public/storybook-static',
        'frontend/Button.stories.ts', 'legacy/.circleci/config.yaml', 'nested/docs', 'docs/reports/other.md',
        'nested/docs/reports/professional-taxonomy-modernization.md', '.github/dependabot.yml']) {
        expect(forbiddenPath(path), path).toBe(true);
    }
    for (const path of ['.github/ISSUE_TEMPLATE/bug.md', 'content/stories/first-day.md', 'tools/testing/local-smoke.mjs',
        'public/documents/file.pdf', 'docs/reports/professional-taxonomy-modernization.md']) {
        expect(forbiddenPath(path), path).toBe(false);
    }
});

it('checks npm aliases, transitive packages and scripts using in-memory manifests', () => {
    expect(forbiddenPackages({ devDependencies: { ui: 'npm:@storybook/vue3@10' }, scripts: { preview: 'storybook dev' } }, {
        packages: { 'node_modules/example/node_modules/ui': { name: 'eslint-plugin-storybook' } },
    })).toEqual(['package.json → preview', 'package.json → ui', 'package-lock.json → node_modules/example/node_modules/ui']);
    expect(forbiddenPackages({ devDependencies: { vitest: '^5' }, scripts: { test: 'vitest run' } }, { packages: {} })).toEqual([]);
});
