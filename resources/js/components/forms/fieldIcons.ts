import type { SemanticIconName } from '@/components/icons/registry';

// Схемы динамических редакторов передают имена полей и ключи, общие для всех языков.
const meanings: readonly [SemanticIconName, RegExp][] = [
    ['password', /password|passphrase|secret|credential|recovery code|one time|two factor|token|invitation code/u],
    ['email', /email|e mail|mailbox|smtp/u],
    ['phone', /phone|mobile|telephone|fax/u],
    ['link', /website|canonical|sitemap|url|link|redirect|slug/u],
    ['calendar', /salary period|pay period|deadline|due at|retain until|issued at|created at|updated at|valid (?:from|until)|available from/u],
    ['currency', /currency|amount|price|cost/u],
    ['salary', /salary|compensation|remuneration|payroll|earnings|wage|budget/u],
    ['map', /visa|passport|travel|relocat|boundary/u],
    ['location', /country|region|location|geograph|address|postal|zip code|city|cities|place|latitude|longitude|distance|radius/u],
    ['certificate', /certificate|certification/u],
    ['security', /permission|privacy|private|consent|terms|secur|policy|legal|authoriz|restrict|access|verification|verified|moderation/u],
    ['view', /visibility|visible|publish contact|public|hidden|preview|indexable/u],
    ['languages', /language|locale|translat|glossar|terminolog|dictionary|hreflang|rtl|ltr/u],
    ['photo', /image|logo|cover image|gallery|avatar|thumbnail|picture|social card|crop/u],
    ['remote', /video|conference|online|remote|hybrid/u],
    ['time', /clock|time|hour|minute|duration/u],
    ['calendar', /\b(?:dates?|weeks?|months?|years?|days?|period|expiration|expires|expiry|scheduled|calendar|holiday|birthday|founded|start|end|published)\b/u],
    ['copy', /copy|clipboard/u],
    ['restore', /reset|restore/u],
    ['comparison', /compar/u],
    ['layout', /width|density|columns?|layout|template/u],
    ['palette', /color|colour|theme|palette|foreground|background|contrast|icon|typography|stroke/u],
    ['attachment', /attachment|upload/u],
    ['resume', /resume|curriculum/u],
    ['file', /\bfile|mime|document type/u],
    ['search', /search|query|keyword|find/u],
    ['sort', /sort|order|rank/u],
    ['filters', /filter|criteria|criterion/u],
    ['ats', /process|stage|pipeline/u],
    ['messages', /message|chat|conversation|contact|feedback|channel/u],
    ['notifications', /notification|alert|digest|remind|marketing/u],
    ['document', /description|summary|body|narrative|content|paragraph|text|bio|instructions|preparation|details|notes?|comment|reason|justification|answer|headline|title|subject|cover letter/u],
    ['candidates', /department|team|member|employee|headcount|participant|people|assignee|recruiter|interviewer|organizer/u],
    ['profile', /user|profile|first name|last name|full name|candidate|author|owner|surname|person|gender|role|account/u],
    ['companies', /company|companies|organization|office|branch|employer|industry|business|brand|headquarters|workplace/u],
    ['skills', /skill|technolog|qualif|proficien/u],
    ['education', /educat|school|degree|course|diploma|university/u],
    ['jobs', /profession|occupation|career|position|vacanc|job|employment|hiring|work|application|recruit|experience/u],
    ['category', /categor|taxonomy|reference|catalog|group|section|classification|kind|type|tag|format/u],
    ['verification', /status|state|enabled|disabled|available|active|approval|approved|check|complete/u],
    ['statistics', /number|count|total|metric|statistic|rate|estimate|limit|quota|priority|score|rating|weight|size|quantity|opening|report|views|minimum|maximum/u],
    ['history', /history|version|revision|audit/u],
    ['help', /support|help|faq|question/u],
    ['settings', /setting|preference|config|mode|behavior|flag|code|identifier|namespace|sqlite|runtime|host|json|storage|memory|cache/u],
];

export function fieldIcon(key: string | number | undefined, fallback: SemanticIconName = 'edit'): SemanticIconName {
    const field = String(key ?? '').split('.').pop() ?? '';
    const words = field.replace(/([a-z])([A-Z])/gu, '$1 $2').toLowerCase().replace(/[^a-z0-9]+/gu, ' ');
    return meanings.find(([, pattern]) => pattern.test(words))?.[0] ?? fallback;
}
