import { execFileSync } from 'node:child_process';
import { lstatSync, realpathSync } from 'node:fs';
import { resolve, win32 } from 'node:path';
import { pathToFileURL } from 'node:url';
import { parseArgs } from 'node:util';
import { gates, npm, php, phpTest, project, taxonomyChecks, verify } from './quality.mjs';

class InputError extends Error {}

const javascript = /^(?:(?:resources\/js|tests\/(?:js|visual|visual-routes|e2e))\/.+\.(?:[cm]?js|ts|vue)|tools\/.+\.mjs|[^/]+\.config\.[cm]?js|public\/(?:pwa\/offline|service-worker)\.js)$/u;
const styles = /^(?:resources\/(?:scss|pwa)\/.+|tests\/visual\/screenshot)\.scss$/u;
const backend = /^(?:(?:app|bootstrap|config|database|lang|routes|tests|tools)\/.+\.php|artisan|public\/index\.php|rector\.php)$/u;
const protectedFile = /^(?:database\/migrations|resources\/js\/generated|tools\/deployment)\/|^database\/data\/icons\/reference-categories\.php$|(?:\.generated\.|\.min\.)/u;
const prettier = ['eslint.config.js', 'tests/e2e/browser-vitals.spec.js'];
const eslint = [process.execPath, 'node_modules/eslint/bin/eslint.js', '--max-warnings=0'];
const stylelint = [process.execPath, 'node_modules/stylelint/bin/stylelint.mjs', '--max-warnings=0'];
const pint = [php, 'vendor/bin/pint'];
const cache = ['--cache', '--cache-strategy', 'content'];

function gitFiles(...args) {
    return execFileSync('git', [...args, '-z'], { cwd: project, encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 })
        .split('\0').filter(Boolean);
}

export function changes(read = gitFiles) {
    const staged = new Set(read('diff', '--cached', '--name-only', '--no-renames'));
    const modified = read('diff', '--name-only', '--no-renames');
    const untracked = read('ls-files', '--others', '--exclude-standard');
    return { staged, files: [...new Set([...staged, ...modified, ...untracked])].sort() };
}

// Never let a filename supplied by Git expand into another path or a tool option.
export function regularFile(file, root = project) {
    if (win32.isAbsolute(file) || file.startsWith('-') || /[\p{Cc}*?{}[\]\\!]/u.test(file) || file.split('/').some(part => !part || part === '..' || part === '.')) {
        throw new InputError('Путь не подходит для безопасной обработки. Проверьте имена изменённых файлов.');
    }
    const path = resolve(root, file);
    const stat = lstatSync(path, { throwIfNoEntry: false });
    if (!stat) return false;
    if (!stat.isFile() || stat.nlink !== 1 || realpathSync(path) !== resolve(realpathSync(root), file)) {
        throw new InputError('Проверка остановлена. Вместо обычного исходного файла обнаружена ссылка или каталог.');
    }
    return true;
}

// Keep argv within OS limits, including worktrees with thousands of changes.
function batches(command, files) {
    const output = [];
    let size = 0;
    for (const file of files) {
        const bytes = Buffer.byteLength(file) + 3;
        if (!output.length || size + bytes > 24000) {
            output.push([...command, '--']);
            size = 0;
        }
        output.at(-1).push(file);
        size += bytes;
    }
    return output;
}

export function checks({ all = false, fix = false, files = [], staged = new Set() }, exists = regularFile) {
    if (all && fix) throw new InputError('Для исправления изменённых файлов используйте npm run doctor:fix.');
    const plan = {};
    const touched = pattern => all || files.some(file => pattern.test(file));
    const present = files.filter(file => (backend.test(file) || javascript.test(file) || styles.test(file)) && exists(file));
    const targets = pattern => present.filter(file => pattern.test(file));
    const js = targets(javascript);
    const scss = targets(styles);
    const server = targets(backend);
    const editable = names => names.filter(file => !staged.has(file) && !protectedFile.test(file));
    const add = (name, commands) => { if (commands.length) plan[name] = commands; };

    if (fix) {
        add('fix', [
            ...batches(pint, editable(server)),
            ...batches([...eslint, '--fix', '--fix-type', 'layout,problem,suggestion'], editable(js)),
            ...batches([...stylelint, '--fix=strict'], editable(scss)),
            ...batches([process.execPath, 'node_modules/prettier/bin/prettier.cjs', '--write'], editable(js.filter(file => prettier.includes(file)))),
        ]);
    }

    const nodeConfig = touched(/^(?:package(?:-lock)?\.json|.*\.config\.[cm]?js)$/u);
    const phpConfig = touched(/^(?:composer\.(?:json|lock)|phpstan\.neon|pint\.json|rector\.php)$/u);
    if (nodeConfig) {
        plan.lint = [npm('lint'), npm('check:format')];
    } else {
        add('lint', [...batches([...eslint, ...cache], js), ...batches([...stylelint, ...cache], scss)]);
        if (js.some(file => prettier.includes(file))) plan.format = [npm('check:format')];
    }
    if (nodeConfig || touched(/^(?:resources\/js\/|tests\/js\/|tsconfig\.json)/u)) plan.types = [npm('check:types')];
    if (nodeConfig || touched(javascript)) plan.imports = [npm('audit:dependencies'), npm('check:unused-files')];
    if (touched(/^resources\/views\//u)) plan.templates = [npm('check:views')];
    if (touched(/^composer\.(?:json|lock)$/u)) plan.composer = [['composer', 'validate', '--strict']];
    if (phpConfig || touched(backend)) {
        add('pint', touched(/^(?:pint\.json|composer\.lock)$/u) ? [[...pint, '--test']] : batches([...pint, '--test'], server));
        // PHPStan reuses its dependency cache only with a stable set of paths.
        plan.phpstan = [[php, 'vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=2G']];
        const migrations = server.filter(file => file.startsWith('database/migrations/'));
        add('migrations', all ? [[...plan.phpstan[0], '-v', 'database/migrations']] : batches(plan.phpstan[0], migrations));
        add('eloquent', all ? [['composer', 'check:eloquent']] : batches([php, 'tools/architecture/check-database.php', 'eloquent'], server));
    }
    const generatorMode = touched(/^tools\/api\/check-mode\.php$/u);
    if (generatorMode || touched(/^(?:app\/Enums\/|tools\/enums\/|resources\/js\/generated\/enums\/)/u)) plan.enums = [['composer', 'enums:check']];
    if (generatorMode || touched(/^(?:tools\/validation\/|app\/Http\/Requests\/|resources\/js\/generated\/validation(?:Rules\.ts|\/))/u)) {
        plan.validation = [[php, 'tools/validation/audit.php'], [php, 'tools/validation/client-rules.php', '--check']];
    }
    if (touched(/^(?:tools\/api\/|tools\/perf\/inventory\.php|routes\/|app\/Http\/|resources\/contracts\/|resources\/js\/(?:types\/openapi\.generated\.ts|generated\/(?:apiRoutes[./]|pagePaths\.ts)))/u)) {
        plan.api = [[php, 'tools/api/openapi.php', '--check'], npm('check:api-types'), [php, 'tools/perf/inventory.php', '--check']];
    }
    if (nodeConfig || touched(/^tools\/(?:execution|testing)\//u)) plan.tools = [npm('test:tools')];
    if (touched(/^(?:tools\/occupations\/|database\/data\/(?:occupations\/|system\/locales\.json))/u)) plan.taxonomy = taxonomyChecks;
    if (touched(/^(?:tools\/icons\/|app\/(?:Support|Actions|Console\/Commands)\/Icons\/|database\/data\/(?:icons\/|navigation\/public\.json|system\/locales\.json|occupations\/lpk\/catalog\.json)|resources\/js\/(?:components\/icons\/|.*\.vue$))/u)) {
        plan.icons = [[process.execPath, 'tools/icons/generate.mjs', '--check'], phpTest('tests/Feature/Icons/LucideCatalogTest.php')];
    }
    if (touched(/^resources\/js\/modules\/public\/content\/changelog.*\.json$/u)) plan.journal = [npm('check:changelog')];
    if (all) {
        plan.rules = [[php, 'vendor/bin/rector', 'process', '--dry-run', '--no-progress-bar'], ['composer', 'check:restrictions']];
        plan.ui = [npm('check:input-actions'), npm('check:navigation-actions')];
        plan.catalogs = [npm('check:localization'), npm('check:components'), npm('check:visual-coverage'), npm('check:tokens')];
    }
    if (!all && touched(/^(?:app\/Http\/Controllers\/|routes\/|resources\/js\/.*\.vue$)/u)) {
        plan.inventory = [npm('check:visual-coverage')];
    }
    plan.git = gates.git;
    return plan;
}

export function doctor(args, { read = changes, run, log = console.log } = {}) {
    const { values } = parseArgs({ args, options: {
        all: { type: 'boolean' }, fix: { type: 'boolean' }, plan: { type: 'boolean' }, help: { type: 'boolean', short: 'h' },
    } });
    if (values.help) {
        log('npm run doctor проверяет изменения в Git, включая новые файлы.');
        log('npm run doctor:fix исправляет доступные файлы за пределами индекса и повторяет проверки.');
        log('npm run doctor:all проверяет весь проект без исправлений.');
        log('Добавьте -- --plan к команде для просмотра списка проверок без запуска.');
        return 0;
    }
    const inputs = values.all ? {} : read();
    const catalog = checks({ ...inputs, ...values });
    if (values.plan) {
        for (const [name, commands] of Object.entries(catalog)) log(name + ' · ' + commands.length);
        return 0;
    }
    if (values.fix && !catalog.fix) log('Нет изменённых файлов для безопасного исправления вне индекса Git.');
    const results = verify(Object.keys(catalog), run, message => {
        if (!message.startsWith('[')) log(message);
        else log(message.split(' -- ')[0]);
    }, { catalog, detailed: true, onGate: result => {
        const errors = result.errors ? ' · ошибок ' + result.errors : '';
        log(result.name + ' · ' + result.durationMs + ' мс' + errors);
    } });
    const failures = results.filter(result => result.status !== 'passed');
    if (failures.length) log('Требуют внимания группы ' + failures.map(item => item.name).join(', '));
    else log('Проверки пройдены.');
    return failures.length ? 1 : 0;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    try { process.exitCode = doctor(process.argv.slice(2)); }
    catch (error) {
        const usage = error.code?.startsWith('ERR_PARSE_ARGS_')
            ? 'Проверьте параметры команды через npm run doctor -- --help.'
            : 'Не удалось подготовить проверку. Проверьте доступность Git и права на чтение файлов.';
        console.error(error instanceof InputError ? error.message : usage);
        process.exitCode = 2;
    }
}
