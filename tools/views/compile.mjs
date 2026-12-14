import assert from 'node:assert/strict';
import { existsSync, mkdirSync, readdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { babelParse, compileScript, compileTemplate, parse } from 'vue/compiler-sfc';

// Lower the data-only subset used for the first HTML to a portable render plan.
// No JS source is evaluated on the host. Unknown syntax must fail the build.
const views = fileURLToPath(new URL('../../resources/views/', import.meta.url));
const target = fileURLToPath(new URL('../../resources/rendering/views.generated.json', import.meta.url));
const helperSource = readFileSync(new URL('../../app/Services/ContentManagement/Rendering/ViewHelpers.php', import.meta.url), 'utf8');
const helpers = new Set([...helperSource.matchAll(/'(\w+)' =>/g)].map(match => match[1]));
const tagName = file => file.replace(/^components\//, '').replace(/\.vue$/, '').replace(/(^|[-/])(\w)/g, (_, sep, ch) => ch.toUpperCase());
const directives = new Set(['if', 'else-if', 'else', 'for', 'bind', 'html']);
const binary = new Set(['??','||','&&','===','!==','>','>=','<','<=','+','-','*','/']);
const trusted = new Map([
    ['components/public/body.vue', 'content.bodyHtml'],
    ['components/public/paragraph.vue', 'lines(text)'],
    ['emails/contact-message.vue', 'lines(contact.message)'],
    ['emails/job-applied.vue', 'lines(application.cover_letter ?? mailStrings.noCoverLetter)'],
]);

function expression(node) {
    switch (node.type) {
        case 'NullLiteral': return null;
        case 'StringLiteral': case 'NumericLiteral': case 'BooleanLiteral': return node.value;
        case 'Identifier': return ['var', node.name];
        case 'MemberExpression': case 'OptionalMemberExpression':
            return ['get', expression(node.object), node.computed ? expression(node.property) : node.property.name];
        case 'UnaryExpression':
            assert.equal(node.operator, '!');
            return ['!', expression(node.argument)];
        case 'ConditionalExpression': return ['?', expression(node.test), expression(node.consequent), expression(node.alternate)];
        case 'LogicalExpression': case 'BinaryExpression':
            if (node.operator === '!=' && node.right.type === 'NullLiteral') return ['!==', expression(node.left), null];
            if (node.operator === '==' && node.right.type === 'NullLiteral') return ['===', expression(node.left), null];
            assert(binary.has(node.operator), 'Unsupported operator ' + node.operator);
            return [node.operator, expression(node.left), expression(node.right)];
        case 'ObjectExpression': case 'ArrayExpression':
            return ['list', ...(node.properties ?? node.elements).map(part => {
                if (part.type === 'SpreadElement') return ['spread', expression(part.argument)];
                if (part.type !== 'ObjectProperty') return ['item', expression(part)];
                return ['pair', part.computed ? expression(part.key) : part.key.name ?? part.key.value, expression(part.value)];
            })];
        case 'CallExpression':
            assert(node.callee.type === 'Identifier' && helpers.has(node.callee.name), 'Unsupported helper ' + node.callee.name);
            return ['call', node.callee.name, ...node.arguments.map(expression)];
        default: throw new Error('Unsupported Vue expression ' + node.type);
    }
}

function value(expr) {
    const code = expr.content;
    try {
        return expression(babelParse('(' + code + ')').program.body[0].expression);
    } catch (error) {
        throw new Error(code + ': ' + error.message, { cause: error });
    }
}

// A chain of literal comparisons (notably icon names) has a direct lookup on the host.
function optimize(op) {
    if (op[0] !== 'if' || op.length < 3) return op;
    const cases = Object.create(null);
    const key = op[1][0]?.[1]?.[1];
    for (const [test, result] of op.slice(1)) {
        if (test[0] !== '===' || test[1][0] !== 'var' || key !== test[1][1]
            || typeof test[2] !== 'string' || Object.hasOwn(cases, test[2])) return op;
        cases[test[2]] = result;
    }
    return ['switch', key, cases];
}

// A misspelled prop would otherwise become an empty string on the PHP host.
function checkScope(node, scope) {
    if (!node || typeof node !== 'object') return;
    if (node[0] === 'each') {
        const [, source, item, key, body] = node;
        checkScope(source, scope);
        checkScope(body, new Set([...scope, item, key]));
        return;
    }
    if (node[0] === 'var' || node[0] === 'switch') {
        assert(scope.has(node[1]), 'Undeclared template variable ' + node[1]);
    }
    for (const child of Object.values(node)) checkScope(child, scope);
}

export function compileView(file, src, names) {
    const { descriptor, errors } = parse(src, { filename: file });
    assert.deepEqual(errors, []);
    assert(descriptor.template && !descriptor.script && !descriptor.styles.length);
    let props = [];
    if (descriptor.scriptSetup) {
        const { scriptSetupAst } = compileScript(descriptor, { id: file });
        assert.equal(scriptSetupAst.length, 1, 'Prepare data outside the template');
        const call = scriptSetupAst[0].expression;
        assert.equal(call.callee.name, 'defineProps');
        props = call.arguments[0].elements.map(item => {
            assert.equal(item.type, 'StringLiteral');
            return item.value;
        });
    }
    const result = compileTemplate({ source: descriptor.template.content, filename: file, id: file, ssr: true, ssrCssVars: [] });
    assert.deepEqual(result.errors, []);

    function children(nodes) {
        const out = [];
        for (const n of nodes) {
            if (n.type === 3) continue;
            if (n.type === 2) { out.push(['text', n.content]); continue; }
            if (n.type === 5) { out.push(['text', value(n.content)]); continue; }
            assert.equal(n.type, 1, 'Unexpected template node');
            const attrs = {};
            const dirs = {};
            for (const prop of n.props) {
                if (prop.type === 6) {
                    if (prop.name !== 'key') attrs[prop.name] = prop.value?.content ?? true;
                } else {
                    assert(directives.has(prop.name), 'Unsupported directive ' + prop.name);
                    if (prop.name !== 'bind') dirs[prop.name] = prop;
                    else if (!prop.arg) {
                        assert.equal(prop.exp.content, '$attrs');
                        attrs.$attrs = true;
                    } else {
                        assert(prop.arg.isStatic);
                        if (prop.arg.content !== 'key') attrs[prop.arg.content] = value(prop.exp);
                    }
                }
            }
            const nested = children(n.children);
            let tag = n.tag;
            if (tag === 'component') {
                assert(['script', 'style', 'title', 'link', 'meta'].includes(attrs.is));
                tag = attrs.is;
                delete attrs.is;
            }
            assert(/^[A-Za-z][\w:-]*$/.test(tag));
            let op;
            if (tag === 'template') op = ['group', nested];
            else if (tag === 'slot') op = ['slot'];
            else if (/^[A-Z]/.test(tag)) {
                assert(names.has(tag), 'Unknown component ' + tag);
                op = ['component', names.get(tag), attrs, nested];
            } else {
                if (dirs.html) {
                    assert(trusted.get(file) === dirs.html.exp.content && !nested.length, 'Unsafe v-html in ' + file);
                    nested.push(['html', value(dirs.html.exp)]);
                }
                op = ['tag', tag, attrs, nested];
            }
            if (dirs.for) {
                const { source, value: row, key, index } = dirs.for.forParseResult;
                assert(row && !index && /^\w+$/.test(row.content) && (!key || /^\w+$/.test(key.content)), 'Use simple loop variables');
                op = ['each', value(source), row.content, key?.content, op];
            }
            if (dirs.if) op = ['if', [value(dirs.if.exp), op]];
            else if (dirs.else || dirs['else-if']) {
                assert.equal(out.at(-1)?.[0], 'if');
                out.at(-1).push([dirs.else ? true : value(dirs['else-if'].exp), op]);
                continue;
            }
            out.push(op);
        }
        return out.map(optimize);
    }
    const nodes = children(descriptor.template.ast.children);
    checkScope(nodes, new Set([...props, '$attrs']));
    return { props, nodes };
}

export function buildViews(check = false) {
    const files = readdirSync(views, { recursive: true }).sort();
    assert(!files.some(file => file.endsWith('.php')), 'Use Vue SFCs for server views');
    const names = new Map(files.filter(path => path.endsWith('.vue')).map(path => [tagName(path), path]));
    assert.equal(names.size, files.filter(path => path.endsWith('.vue')).length, 'Duplicate component name');
    const data = {};
    for (const file of names.values()) {
        try { data[file] = compileView(file, readFileSync(views + file, 'utf8'), names); }
        catch (error) { throw new Error(file + ': ' + error.message, { cause: error }); }
    }
    const json = JSON.stringify(data) + '\n';
    if (existsSync(target) && readFileSync(target, 'utf8') === json) return;
    if (check) throw new Error('Run npm run views:generate to refresh the server render plan');
    mkdirSync(dirname(target), { recursive: true });
    const temp = target + '.' + process.pid;
    writeFileSync(temp, json);
    renameSync(temp, target);
}

export function serverViews() {
    return {
        name: 'jobboard-vue-views',
        buildStart() { buildViews(); },
        handleHotUpdate({ file, server }) {
            if (!file.startsWith(views) || !file.endsWith('.vue')) return;
            buildViews();
            server.ws.send({ type: 'full-reload' });
            return [];
        },
    };
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    buildViews(process.argv.includes('--check'));
    console.log('VUE VIEWS VERIFIED');
}
