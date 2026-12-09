import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import path from 'node:path';

const root = path.resolve(import.meta.dirname, '../..');
const built = path.join(root, 'storybook-static');
const { entries } = JSON.parse(readFileSync(path.join(built, 'index.json'), 'utf8'));
const normalized = (name) => name.replace(/[^\p{L}\p{N}]/gu, '').toLowerCase();
const stories = Object.values(entries).filter((entry) => entry.type === 'story');
const docs = Object.values(entries).filter((entry) => entry.type === 'docs');

for (const [folder, topic, prefix] of [['ui', 'UI', 'Ui'], ['forms', 'Forms', 'Form']]) {
    const barrel = readFileSync(path.join(root, 'resources/js/components', folder, 'index.js'), 'utf8');
    const names = [...barrel.matchAll(new RegExp(`default\\s+as\\s+(${prefix}\\w+)`, 'g'))].map(([, name]) => name);
    assert.ok(names.length, `Could not read ${topic} component exports`);
    const caption = (name) => normalized(topic === 'UI' ? name.slice(2) : name);
    for (const name of names) {
        assert.ok(stories.some((story) => story.title.startsWith(topic + '/') && normalized(story.title.split('/').at(-1)) === caption(name)),
            `Missing Storybook stories for ${name}`);
        assert.ok(docs.some((story) => story.title.startsWith(topic + '/') && normalized(story.title.split('/').at(-1)) === caption(name)),
            `Missing component Docs for ${name}`);
    }
}
for (const name of ['hot', 'storage', 'index.php', 'build']) {
    assert.equal(existsSync(path.join(built, name)), false, `The application’s ${name} appeared in the Storybook site`);
}
console.log(`${stories.length} executable stories, ${docs.length} component Docs entries`);
console.log('STORYBOOK VERIFIED');
