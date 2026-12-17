import { useState } from 'react';

const KEY = 'editor-hidden-sidebars';

export type Sidebar = 'tools' | 'inspector';

/** Which sidebars are tucked away beside the canvas, remembered per browser. */
export function useHiddenSidebars() {
    const [hidden, setHidden] = useState<Record<Sidebar, boolean>>(() => {
        const saved = window.localStorage.getItem(KEY)?.split(' ') ?? [];

        return {
            tools: saved.includes('tools'),
            inspector: saved.includes('inspector'),
        };
    });

    function setSidebarHidden(side: Sidebar, value: boolean) {
        setHidden((current) => {
            const next = { ...current, [side]: value };
            window.localStorage.setItem(
                KEY,
                Object.keys(next)
                    .filter((name) => next[name as Sidebar])
                    .join(' '),
            );

            return next;
        });
    }

    return [hidden, setSidebarHidden] as const;
}
