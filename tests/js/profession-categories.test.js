import { describe, expect, it } from 'vitest';
import { professionCategories, professionLabel } from '@/components/forms/professionCategories';

describe('professionLabel', () => {
    it.each([
        ['lt', '  „žuvų ekspertas (ES)“  ', '„Žuvų ekspertas (ES)“'],
        ['lt', 'i\u0307\u0301monės vadovas', 'I\u0301monės vadovas'],
        ['ru', '«инженер АСУ»', '«Инженер АСУ»'],
        ['tr', '“iş analisti”', '“İş analisti”'],
        ['en', '3d CAD designer', '3D CAD designer'],
        ['en', '🚀 DevOps engineer', '🚀 DevOps engineer'],
        ['en', ' 123 ', '123'],
        ['en', '   ', ''],
    ])('capitalizes only the first letter of %s %s', (locale, input, expected) => {
        expect(professionLabel(input, locale)).toBe(expected);
    });
});

describe('professionCategories', () => {
    it('uses the selected alphabet for both headings and titles on every locale change', () => {
        const rows = [
            { id: '1', ids: ['1'], name: 'juvelyras', categoryId: '4', categoryName: 'juvelyrika' },
            { id: '2', ids: ['2'], name: 'ylų gamintojas', categoryId: '4', categoryName: 'juvelyrika' },
            { id: '3', ids: ['3'], name: 'inžinierius', categoryId: '8', categoryName: 'ypatingi darbai' },
        ];
        const titles = locale => professionCategories(rows, locale, 'Kita')
            .map(({ name, items }) => [name, items.map(item => item.name)]);
        expect(titles('lt')).toEqual([
            ['Ypatingi darbai', ['Inžinierius']],
            ['Juvelyrika', ['Ylų gamintojas', 'Juvelyras']],
        ]);
        expect(titles('en')).toEqual([
            ['Juvelyrika', ['Juvelyras', 'Ylų gamintojas']],
            ['Ypatingi darbai', ['Inžinierius']],
        ]);
    });

    it('regroups appended pages without mutating earlier results or splitting a selection', () => {
        const first = Object.freeze([
            Object.freeze({
                id: '7', ids: Object.freeze(['7', '2']), name: ' tester ', categoryId: '9', code: 'QA',
            }),
        ]);
        const initial = professionCategories(first, 'en', 'Other');
        const next = professionCategories([
            ...first,
            { id: '4', ids: ['4'], name: 'analyst', categoryId: '9', categoryName: 'IT' },
            { id: '6', ids: ['6'], name: 'painter', categoryId: '3', categoryName: 'Arts' },
        ], 'en', 'Other');
        expect(next.map(group => group.id)).toEqual(['3', '9']);
        expect(next[1].name).toBe('IT');
        expect(next[1].items).toMatchObject([
            { id: '4', ids: ['4'], name: 'Analyst' },
            { id: '7', ids: ['7', '2'], name: 'Tester', code: 'QA' },
        ]);
        expect(initial[0].name).toBe('Other');
        expect(initial[0].items).toMatchObject([{ id: '7', name: 'Tester' }]);
        expect(first[0].name).toBe(' tester ');
        expect(professionCategories([], 'en', 'Other')).toEqual([]);
    });

    it('keeps distinct category IDs for matching translations and groups unclassified rows', () => {
        const groups = professionCategories([
            { id: '1', ids: ['1'], name: 'певец', categoryId: '2', categoryName: 'Искусство' },
            { id: '2', ids: ['2'], name: 'скульптор', categoryId: '3', categoryName: 'Искусство' },
            { id: '3', ids: ['3'], name: 'фельдшер', categoryName: '  ' },
            { id: '4', ids: ['4'], name: 'врач' },
        ], 'ru', 'Другое');
        expect(groups.map(group => group.id)).toEqual(['other', '2', '3']);
        expect(groups[0].name).toBe('Другое');
        expect(groups[0].items.map(item => item.name)).toEqual(['Врач', 'Фельдшер']);
    });
});
