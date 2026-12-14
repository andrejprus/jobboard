import { babelParse, parse } from 'vue/compiler-sfc';

// Word boundaries include the two common ways of naming fields (is_demo and isDemo).
// Keep streaming limits, pagination, form field lengths and upstream provider throttling independent.
const markers = [
    /(?:^|[^a-z])(?:demo|demonstration|is_demo|demo_mode|hosted_preview|preview_only|jobboard_preview)(?=[^a-z]|$)/iu,
    /(?:\b|[a-z])(?:Demo|HostedPreview|PreviewOnly|PrepareRolePreview)(?=[A-Z]|\b)|\bdemo(?=[A-Z])/u,
    /@preview\.invalid\b|\bpreview-sign-in\b/u,
];

const entitlements = [
    /\b(?:paywall\w*|subscribed|requires_?plan|has_?plan|on_?trial|upgrade_?account)\b/iu,
    /\b(?:is|requires?|has|check|ensure|only|enforce)_?(?:paid|premium|pro_?plan|subscription|active_?subscription|paid_?plan|premium_?plan|feature_?access)\b/iu,
    /\b(?:free|paid|premium|pro|subscribers?)[_-]?(?:plan|tier|only|feature)\b/iu,
    /\b(?:plan|tariff|subscription|billing)_?(?:limit|tier|feature|gate|restriction|locked|expired|required)\b/iu,
    /\b(?:upgrade_?(?:plan|required|to_?pro|to_?premium)|trial_?(?:expired|limit|ended|ends_?at))\b/iu,
    /(?:plan|tier|tariff|subscription)(?:\?\.|->|\.)?(?:allows|can|hasFeature|includesFeature)\s*\(/iu,
    /\b(?:plan|tier|tariff|subscription)\b[^;\n]*?[!=]={1,2}\s*(?:\w+::|\w+\.|['"])?(?:premium|paid|pro|free|starter|enterprise)\b/iu,
];

const quotas = [
    /\b(?:company_exists|already_has_company|one_company_per_[a-z]+)\b|(?:abort_if|ApiProblem::when)\s*\([^;]*->(?:ownedCompanies|company)\(\)->exists\(\)/iu,
    /\bmax_?(?:active_?|saved_?|published_?|free_?|allowed_?)?(?:jobs|vacancies|resumes|applications|companies|team_?members|users|projects|job_?posts|employees|messages|searches|alerts|photos|attachments|documents|teams|listings)(?:_?per_?\w+)?\b/iu,
    /\b(?:active_?|saved_?|published_?|free_?|company_?|user_?|employer_?|team_?|office_?)?(?:job|vacanc(?:y|ie)|resume|application|skill|compan(?:y|ie)|user|project|messages|saved_?search|photo|alert|upload|attachment|document|team|member|listing|candidate|post|advert|hiring|publication)s?_?(?:quota|limit|cap)(?:_?reached|_?exceeded)?\b/iu,
    /\b(?:(?:user|employer|company|plan|trial|account|free)_?quota|quota_?(?:reached|remaining)|(?:check|enforce|assert|has)_?(?:quota|remaining_?quota))\b/iu,
    /max-(?:skills|files|attachments)=["'][^"'\n]*(?:[2-9]|[1-9]\d+)/iu,
];
const countGate = /(?:->count\(\)|\bcount\(\s*\$\w+\s*\)|\.length)\s*>=\s*(?:\d+|\$\w*[Ll]imit\b)/u;

const simulated = [
    /\b(?:mock|fake|dummy|simulate|stub|noop|pretend)(?:ed)?_?(?:success|response|save|delete|update|request|upload|action|write|submit|send|create|operation)\b/iu,
    /\b(?:not_?implemented(?:exception|error)?|todo_?action|placeholder_?action)\b/iu,
    /\b(?:Promise\.resolve|resolve)\s*\(\s*\{\s*(?:success|ok)\s*:\s*true\s*[,}]/iu,
    /\b(?:Http|Mail|Notification|Queue|Event|Storage|Bus)::fake\s*\(/u,
];
const fakeStatus = /\b(?:return|resolve)\s*\(?\s*(?:response\(\)->json\()?\s*[[{]\s*['"]?(?:success|status|ok)['"]?\s*(?:=>|:)\s*(?:true|['"]success['"])\s*[}\]]/iu;
const mutation = /\b(?:async\s+)?function\s+(?:store|create|publish|submit|save|update|remove|delete|destroy|upload|send|persist|handle|__invoke)\w*\s*\([^)]*\)\s*(?::\s*[\w\\?|<>]+)?\s*\{\s*(?:return\s+(?:true|(?:response\(\)->json|json)\s*\(\s*\[\s*['"](?:success|ok)['"]\s*=>\s*true\s*\]\s*\)|response\(\)->noContent\(\)|\{\s*(?:ok|success)\s*:\s*true\s*\})\s*;?)?\s*\}/giu;
const matches = (patterns, code) => patterns.some(pattern => pattern.test(code));

function markerRule(file) {
    if (file.startsWith('config/') || file === '.env.example') return 'configuration';
    if (file.startsWith('database/')) return 'seed';
    if (file.includes('/Middleware/')) return 'middleware';
    if (file.includes('/Policies/')) return 'policy';
    if (file.includes('/Enums/')) return 'enum';
    return 'condition';
}

export function inspectCode(file, source, metrics, issue) {
    const rule = 'demo.' + markerRule(file);
    const flag = (line) => issue(line, rule, 'Удалите специальный режим и применяйте обычные права учётной записи.');
    if (matches(markers, file)) flag(1);
    const lines = source.split('\n');
    metrics.lines += lines.length - Number(source.endsWith('\n'));
    for (const [index, raw] of lines.entries()) {
        const line = index + 1;
        if (matches(markers, raw)) flag(line);
        if (matches(entitlements, raw)) issue(line, 'plan.lock', 'Уберите проверку тарифа из условия доступа к функции.');
        if (matches(quotas, raw)
            || (countGate.test(raw) && /ApiProblem|abort|throw|if\s*\(|:disabled=|:selection-full=|quota|limit|\?\s*\[\]/iu.test(raw))) {
            issue(line, 'quota.business', 'Снимите квоту на число записей. Сохраните валидацию и обработку по страницам.');
        }
        if (matches(simulated, raw) || (fakeStatus.test(raw) && /\b(?:if|demo|mock|fake|stub|simulate)\b/iu.test(raw))) {
            issue(line, 'operation.simulated', 'Замените имитацию вызовом реальной операции и обработкой результата.');
        }
    }
    for (const match of source.matchAll(mutation)) {
        issue(source.slice(0, match.index).split('\n').length, 'operation.empty', 'Операция записи не выполняет действие.');
    }
    if (/^database\/seeders\/.*Seeder\.php$/u.test(file)) {
        metrics.seeders++;
        if (/\bfunction\s+run\s*\([^)]*\)(?:\s*:\s*void)?\s*\{\s*(?:return\s*;)?\s*\}/u.test(source)) issue(source.slice(0, source.indexOf('function run')).split('\n').length, 'seeder.empty', 'Добавьте создание или обновление исходных записей.');
    }
}

const rekaActions = new Set([
    'AlertDialogAction', 'AlertDialogCancel', 'AlertDialogTrigger',
    'EditableEditTrigger', 'EditableSubmitTrigger', 'EditableCancelTrigger',
    'CalendarPrev', 'CalendarNext', 'PaginationNext', 'PaginationPrev', 'PaginationListItem',
]);

function delegatedComponents(script) {
    const components = new Set();
    if (!script.includes('reka-ui')) return components;
    for (const statement of babelParse(script, { sourceType: 'module', plugins: ['typescript'] }).program.body) {
        if (statement.type !== 'ImportDeclaration' || statement.source.value !== 'reka-ui' || statement.importKind === 'type') continue;
        for (const specifier of statement.specifiers) {
            if (specifier.importKind !== 'type' && rekaActions.has(specifier.imported?.name)) components.add(specifier.local.name);
        }
    }
    return components;
}

function inspectControl(node, metrics, issue, script, delegated, receivesAction) {
    const properties = new Map(node.props.map(prop => [prop.arg?.content ?? prop.name, prop]));
    const value = (key) => properties.get(key)?.exp?.content ?? properties.get(key)?.value?.content ?? '';
    const action = value('click').replace(/\/\*[\s\S]*?\*\//gu, '').trim();
    const destination = ['href', 'to'].find(key => properties.has(key));
    const reload = destination === 'href' && value('href') === '' && value('icon') === 'refresh';
    const missingDestination = destination && !reload && /^(?:#|['"]#?['"]|javascript:\s*void\s*\(0\)|null|undefined)?$/iu.test(value(destination).trim());
    const inputs = /^(?:submit|reset)$/u.test(value('type')) || properties.has('formaction');
    const forwarded = properties.has('bind') || properties.has('on') || [...properties.keys()].some(key => delegated.has(key));
    const noop = /^(?:(?:async\s*)?\([^)]*\)\s*=>\s*)?(?:\{\s*\}|(?:void\s+0|false|true|undefined|null|noop(?:\(\))?)\s*;?)?$/u;
    const inert = properties.has('disabled') && (properties.get('disabled').type === 6 || value('disabled') === 'true');
    const tooltip = properties.has('aria-describedby') && properties.has('aria-label') && script.includes('tooltip');
    const wrapper = node.tag === 'UiButton' && node.children.some(child => child.tag === 'slot') && /defineProps/u.test(script);
    const connected = destination || inputs || forwarded || wrapper || tooltip || receivesAction
        || ['pointerdown', 'mousedown', 'click', 'keydown'].some(key => properties.has(key));
    metrics.controls++;
    const handler = /^(\w+)(?:\(\))?$/u.exec(action)?.[1];
    const emptyHandler = handler && new RegExp('(?:function\\s+' + handler + '\\s*\\([^)]*\\)|\\b' + handler + '\\s*=\\s*(?:async\\s*)?\\([^)]*\\)\\s*=>)\\s*\\{\\s*\\}').test(script);
    if (inert || missingDestination || !connected || emptyHandler || (properties.has('click') && noop.test(action))) {
        issue(node.loc.start.line, 'control.dead', 'Подключите действие, отправку формы или действующий адрес. Замените неподвижный образец текстом.');
    } else metrics.connected++;
}

export function inspectVue(file, source, metrics, issue, delegated) {
    const { descriptor, errors } = parse(source, { filename: file });
    for (const error of errors) issue(error.loc?.start?.line ?? 1, 'source.invalid', 'Исправьте синтаксис компонента для проверки.');
    const script = descriptor.scriptSetup?.content ?? descriptor.script?.content ?? '';
    const components = delegatedComponents(script);
    function visit(node, receivesAction = false) {
        if (['button', 'UiButton', 'UiIconButton', 'a', 'UiLink', 'UiAction', 'UiContentLink'].includes(node.tag) || node.props?.some?.(prop => prop.name === 'role' && prop.value?.content === 'button')) {
            inspectControl(node, metrics, issue, script, delegated, receivesAction);
        }
        if (node.tag === 'UiForm' || node.tag === 'form') metrics.forms++;
        if (!Array.isArray(node.children)) return;
        const asChild = components.has(node.tag)
            && node.props.some(prop => prop.name === 'as-child' && !prop.value)
            && node.children.filter(child => child.type === 1).length === 1;
        for (const child of node.children) visit(child, asChild);
    }
    if (descriptor.template?.ast) visit(descriptor.template.ast);
    const withoutComments = source.replace(/<!--[\s\S]*?-->/gu, text => text.replace(/[^\n]/gu, ' '));
    inspectCode(file, withoutComments, metrics, issue);
}
