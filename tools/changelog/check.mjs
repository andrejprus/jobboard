import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const mobileJournal = 'resources/js/modules/public/content/changelog.mobile.lt.json';
const journals = ['resources/js/modules/public/content/changelog.lt.json', mobileJournal];
const catalog = 'resources/js/localization/fixed/changelog.lt.json';
const iconCodes = 'resources/js/components/icons/codes.generated.json';
const identifier = /^[a-z0-9]+(?:-[a-z0-9]+)*$/u;
const isObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);
const normalized = (text) => text.trim().normalize('NFC').replace(/\s+/gu, ' ');

function requireValid(value, message) {
    if (!value) throw new Error(message);
}

function calendarDate(value) {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/u.test(value)) return false;
    const date = new Date(value);
    return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

function validate(readJson) {
    const titles = readJson(catalog).sections;
    requireValid(isObject(titles), 'Нужен литовский каталог названий разделов.');
    const shared = { titles, icons: readJson(iconCodes), entries: new Map(), texts: new Set() };
    for (const file of journals) validateJournal(file, readJson(file), shared);
    return shared.entries;
}

function validateJournal(file, history, { titles, icons, entries, texts }) {
    requireValid(Array.isArray(history) && history.length, 'Нужен JSON со списком дней журнала.');
    let previousDate;

    for (const day of history) {
        requireValid(calendarDate(day?.date), 'Некорректная дата журнала. Нужен формат ГГГГ-ММ-ДД.');
        requireValid(!previousDate || previousDate > day.date, 'Расположите даты от новых к старым, без повторов.');
        requireValid(isObject(day.sections) && Object.keys(day.sections).length, `Добавьте хотя бы один раздел за ${day.date}.`);
        previousDate = day.date;

        for (const [section, changes] of Object.entries(day.sections)) {
            requireValid(file === mobileJournal ? section === 'mobile' : section !== 'mobile',
                `В файле ${file} недопустим раздел «${section}».`);
            requireValid(Object.hasOwn(titles, section) && typeof titles[section] === 'string' && titles[section].trim(),
                `Не указан заголовок для раздела «${section}».`);
            requireValid(Array.isArray(changes) && changes.length, `Добавьте записи за ${day.date} в разделе «${section}».`);

            for (const change of changes) {
                requireValid(typeof change?.id === 'string' && identifier.test(change.id), `Укажите идентификатор записи за ${day.date}.`);
                requireValid(typeof change.icon === 'string' && Object.hasOwn(icons, change.icon),
                    `Укажите корректный код пиктограммы в записи «${change.id}».`);
                requireValid(typeof change.text === 'string' && change.text.trim() && !/[`<>\r\n]/u.test(change.text),
                    `Введите текст записи «${change.id}» одной строкой, без разметки.`);
                const text = normalized(change.text);
                requireValid(!entries.has(change.id) && !texts.has(text), `Запись «${change.id}» повторяется.`);
                entries.set(change.id, text);
                texts.add(text);
            }
        }
    }
}

function git(args, fatal = true) {
    const result = spawnSync('git', args, { encoding: 'utf8', maxBuffer: Infinity });
    if (result.error) throw result.error;
    if (result.status === 0) return result.stdout;
    if (fatal) throw new Error(result.stderr.trim() || 'Не удалось прочитать данные Git.');
    return undefined;
}

function indexedJson(file) {
    const content = git(['show', `:${file}`], false);
    requireValid(content !== undefined, `Добавьте ${file} в индекс Git.`);
    return JSON.parse(content);
}

function previousEntries(history) {
    return history.flatMap(({ sections, changes }) => sections
        ? Object.values(sections).flat()
        : Object.values(changes).flat().map((text) => ({ text })));
}

function checkStaged() {
    if (!git(['diff', '--cached', '--name-only', '-z', '--'])) return;

    const entries = validate(indexedJson);
    // HEAD may predate the split, but every existing journal contributes to the same history.
    const files = git(['rev-parse', '--verify', '--quiet', 'HEAD'], false)
        ? git(['ls-tree', '--name-only', 'HEAD', '--', ...journals]).trim().split('\n').filter(Boolean) : [];
    const previous = files.flatMap(file => previousEntries(JSON.parse(git(['show', `HEAD:${file}`]))));
    const previousIds = new Set(previous.map(({ id }) => id));
    const previousTexts = new Set(previous.map(({ text }) => normalized(text)));
    requireValid([...entries].some(([id, text]) => !previousIds.has(id) && !previousTexts.has(text)),
        'Перед коммитом добавьте новую запись на литовском в журнал сайта или приложения и включите файл в индекс Git.');
    requireValid(git(['diff', '--cached', '--name-only', '--diff-filter=AM', '--', 'README.md']).trim() === 'README.md',
        'Перед коммитом обновите README.md вместе с журналом изменений.');
}

try {
    const options = process.argv.slice(2);
    if (options.length === 0) {
        validate(file => JSON.parse(readFileSync(file, 'utf8')));
    } else {
        requireValid(options.length === 1 && options[0] === '--staged', 'Допустимый параметр проверки журнала: --staged.');
        checkStaged();
    }
    console.log('CHANGELOG VERIFIED');
} catch (error) {
    console.error(`Журнал изменений: ${error.message}`);
    process.exitCode = 1;
}
