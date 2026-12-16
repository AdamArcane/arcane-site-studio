import { describe, expect, it } from 'vitest';
import { mergeBlocks } from './assistant-merge';

const block = (id: string, heading = id) => ({
    type: 'Text',
    props: { id, heading },
});
const ids = (blocks: ReturnType<typeof block>[]) =>
    blocks.map(({ props }) => props.id);

describe('mergeBlocks', () => {
    const base = [block('a'), block('b'), block('c')];

    it('applies updates, removals, and additions', () => {
        const result = [block('a', 'new'), block('n'), block('c')];
        const merged = mergeBlocks(base, result, base);

        expect(merged.content).toEqual(result);
        expect(merged.changes.map(({ id, kind }) => [id, kind])).toEqual([
            ['a', 'updated'],
            ['b', 'removed'],
            ['n', 'added'],
        ]);
        expect(merged.skipped).toEqual([]);
    });

    it('keeps blocks the owner changed, added, or deleted meanwhile', () => {
        const result = [block('a', 'ai'), block('b', 'ai'), block('c', 'ai')];
        const current = [block('a', 'mine'), block('mine'), block('b')];
        const merged = mergeBlocks(base, result, current);

        expect(merged.content).toEqual([
            block('a', 'mine'),
            block('mine'),
            block('b', 'ai'),
        ]);
        expect(merged.skipped.map(({ id }) => id)).toEqual(['a', 'c']);
    });

    it('reorders unless the owner already reordered', () => {
        const result = [block('c'), block('a'), block('b')];

        expect(ids(mergeBlocks(base, result, base).content)).toEqual([
            'c',
            'a',
            'b',
        ]);

        const current = [block('b'), block('a'), block('c')];
        const merged = mergeBlocks(base, result, current);
        expect(merged.content).toEqual(current);
        expect(merged.skipped.length).toBeGreaterThan(0);
    });

    it('does nothing when the change is already there', () => {
        const result = [block('a', 'new'), block('n'), block('c')];
        const merged = mergeBlocks(base, result, result);

        expect(merged.content).toEqual(result);
        expect(merged.changes).toEqual([]);
        expect(merged.skipped).toEqual([]);
    });

    it('undoes by merging in reverse, keeping later edits', () => {
        const result = [block('a', 'new'), block('b'), block('n'), block('c')];
        const current = [
            block('a', 'new'),
            block('b', 'later'),
            block('n'),
            block('c'),
        ];

        expect(mergeBlocks(result, base, current).content).toEqual([
            block('a'),
            block('b', 'later'),
            block('c'),
        ]);
    });

    it('ignores key order', () => {
        const stored = [{ props: { heading: 'a', id: 'a' }, type: 'Text' }];

        expect(
            mergeBlocks(stored, [block('a', 'new')], [block('a')]).changes,
        ).toHaveLength(1);
    });
});
