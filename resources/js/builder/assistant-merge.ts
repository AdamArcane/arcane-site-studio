/**
 * Applies what the assistant changed (base to result) to the page as it is now,
 * leaving alone any block the owner changed in the meantime.
 */
export type Block = { type: string; props: { id: string } };

export type Change = {
    id: string;
    type: string;
    kind: 'added' | 'updated' | 'removed' | 'moved';
};

export type Merge<B extends Block> = {
    content: B[];
    changes: Change[];
    skipped: Change[];
};

/** Compares stored JSON, which does not keep key order. */
export function same(a: unknown, b: unknown): boolean {
    if (a === b) {
        return true;
    }
    if (!a || !b || typeof a !== 'object' || typeof b !== 'object') {
        return false;
    }
    const keys = Object.keys(a);

    return (
        keys.length === Object.keys(b).length &&
        keys.every(
            (key) =>
                key in b &&
                same(
                    (a as Record<string, unknown>)[key],
                    (b as Record<string, unknown>)[key],
                ),
        )
    );
}

export function mergeBlocks<B extends Block>(
    base: B[],
    result: B[],
    current: B[],
): Merge<B> {
    const byId = (blocks: B[]) =>
        new Map(blocks.map((block) => [block.props.id, block]));
    const before = byId(base);
    const after = byId(result);
    const now = byId(current);
    const changes: Change[] = [];
    const skipped: Change[] = [];
    const change = (block: B, kind: Change['kind']) => ({
        id: block.props.id,
        type: block.type,
        kind,
    });
    let content = [...current];

    for (const [id, original] of before) {
        const proposed = after.get(id);
        const mine = now.get(id);

        // Unchanged by the assistant, or already as proposed.
        if (proposed ? same(original, proposed) : !mine) {
            continue;
        }
        if (proposed && mine && same(mine, proposed)) {
            continue;
        }
        const kind = proposed ? 'updated' : 'removed';
        if (!mine || !same(mine, original)) {
            skipped.push(change(original, kind));
            continue;
        }
        content = proposed
            ? content.map((block) => (block.props.id === id ? proposed : block))
            : content.filter((block) => block.props.id !== id);
        changes.push(change(original, kind));
    }

    // Reorder only when the owner has not reordered the same blocks.
    const shared = (blocks: B[]) =>
        blocks
            .map((block) => block.props.id)
            .filter((id) => before.has(id) && after.has(id) && now.has(id));
    const wanted = shared(result);
    if (!same(shared(base), wanted)) {
        const present = shared(content);
        if (same(present, shared(base))) {
            const ordered = wanted.map(
                (id) => content.find((block) => block.props.id === id) as B,
            );
            let next = 0;
            content = content.map((block) =>
                wanted.includes(block.props.id) ? ordered[next++] : block,
            );
            wanted.forEach((id, index) => {
                if (present[index] !== id) {
                    changes.push(change(after.get(id) as B, 'moved'));
                }
            });
        } else if (!same(present, wanted)) {
            wanted.forEach((id, index) => {
                if (present[index] !== id) {
                    skipped.push(change(after.get(id) as B, 'moved'));
                }
            });
        }
    }

    // New blocks follow the block they came after in the result.
    result.forEach((block, index) => {
        const id = block.props.id;
        if (before.has(id) || now.has(id)) {
            return;
        }
        let position = 0;
        for (let earlier = index - 1; earlier >= 0; earlier--) {
            const found = content.findIndex(
                (item) => item.props.id === result[earlier].props.id,
            );
            if (found >= 0) {
                position = found + 1;
                break;
            }
        }
        content.splice(position, 0, block);
        changes.push(change(block, 'added'));
    });

    return { content, changes, skipped };
}
