import { computed, nextTick, onMounted, ref, watch, type Ref } from 'vue';
import { readFaq, writeFaq, type FaqQuestion } from '@/modules/public/content/faq';

interface Options {
    initialIndex?: number;
    mode?: string;
    disabled: boolean;
}

export function useFaqRows(model: Ref<Record<string, unknown>>, props: Options) {
    const rows = computed(() => readFaq(model.value) ?? []);
    const index = ref(props.initialIndex ?? 0);
    const current = computed(() => rows.value[index.value]);
    const category = computed(() => current.value?.category?.trim() || '');
    const creatingCategory = ref(false);
    const incomplete = computed(() => !current.value?.question.trim() || !current.value.answer.trim()
        || (creatingCategory.value && !category.value));
    const groups = computed(() => {
        const map = new Map<string, FaqQuestion[]>();
        for (const row of rows.value) {
            const name = row.category?.trim() || '';
            if (!map.has(name)) map.set(name, []);
            map.get(name)?.push(row);
        }
        return [...map];
    });
    const categoryIndex = computed(() => groups.value.findIndex(([name]) => name === category.value));

    function select(target: number) {
        if (props.disabled || !rows.value[target] || (incomplete.value && target !== index.value)) return;
        creatingCategory.value = false;
        index.value = target;
    }

    async function commit(items: FaqQuestion[], target: number, focus = 'faq-question') {
        if (props.disabled || !items[target]) return;
        model.value = writeFaq(items);
        index.value = target;
        await nextTick();
        document.getElementById(focus)?.focus();
    }

    function update(field: keyof FaqQuestion, value: string) {
        if (props.disabled) return;
        model.value = writeFaq(rows.value.map((row, i) => i === index.value ? { ...row, [field]: value } : row));
    }

    function add(newCategory = false) {
        if (props.disabled) return;
        if (incomplete.value) {
            document.getElementById(!current.value.question.trim() ? 'faq-question' : 'faq-answer')?.focus();
            return;
        }
        const items = [...rows.value];
        const target = newCategory ? items.length : index.value + 1;
        creatingCategory.value = newCategory;
        items.splice(target, 0, { category: newCategory ? '' : category.value, question: '', answer: '' });
        return commit(items, target, newCategory ? 'faq-current-category' : 'faq-question');
    }

    function remove() {
        if (rows.value.length < 2) return;
        const items = rows.value.filter((_, position) => position !== index.value);
        creatingCategory.value = false;
        return commit(items, Math.min(index.value, items.length - 1));
    }

    function move(offset: number) {
        const target = index.value + offset;
        const items = [...rows.value];
        if (!items[target]) return;
        const [item] = items.splice(index.value, 1);
        items.splice(target, 0, item);
        return commit(items, target);
    }

    function moveCategory(offset: number) {
        const items = [...groups.value];
        const target = categoryIndex.value + offset;
        if (!items[target]) return;
        const [group] = items.splice(categoryIndex.value, 1);
        items.splice(target, 0, group);
        const ordered = items.flatMap(([, questions]) => questions);
        return commit(ordered, ordered.indexOf(current.value), 'faq-current-category');
    }

    function rename(value: string) {
        if (!category.value) return;
        creatingCategory.value = false;
        const items = rows.value.map(row => row.category?.trim() === category.value ? { ...row, category: value.trim() } : row);
        return commit(items, index.value, 'faq-current-category');
    }

    function copy(row: FaqQuestion) {
        const items = [...rows.value];
        items[index.value] = { question: row.question, answer: row.answer, category: category.value || row.category };
        return commit(items, index.value);
    }

    let initialized = false;
    function initialize() {
        if (props.disabled || initialized || !rows.value.length) return;
        initialized = true;
        if (!current.value) index.value = 0;
        if (props.mode === 'group') void nextTick(() => document.getElementById('faq-new-name')?.focus());
        if (props.mode === 'question' || props.mode === 'category') void add(props.mode === 'category');
    }
    onMounted(initialize);
    watch(() => props.disabled, initialize);
    watch(rows, items => {
        if (!items[index.value]) index.value = 0;
    });

    return {
        rows, index, current, category, groups, categoryIndex, incomplete, creatingCategory,
        select, update, add, remove, move, moveCategory, rename, copy,
    };
}
