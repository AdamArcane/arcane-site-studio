// @vitest-environment happy-dom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { describe, expect, it, vi } from 'vitest';
import { BlockInspector } from './block-inspector';
import type { InspectorTab } from './block-inspector';

vi.mock('@puckeditor/core', () => ({
    Puck: { Fields: () => <div>Content fields</div> },
    usePuck: () => ({
        selectedItem: { type: 'SocialLinks', props: { id: 'social' } },
        getPermissions: () => ({ edit: true }),
        getSelectorForId: () => ({ index: 0 }),
        dispatch: vi.fn(),
    }),
}));

describe('block inspector', () => {
    it('removes social appearance controls when switching tabs', async () => {
        const container = document.createElement('div');
        document.body.append(container);
        const root = createRoot(container);
        const theme = {
            accent: '#702323',
            surface: '#ffffff',
            headingFont: 'serif' as const,
            bodyFont: 'sans' as const,
        };
        const render = async (tab: InspectorTab) => {
            await act(async () => {
                root.render(
                    <BlockInspector
                        theme={theme}
                        tab={tab}
                        onTabChange={() => {}}
                    />,
                );
            });
        };

        await render('Style');
        expect(container.textContent).toContain('Social link appearance');
        for (const tab of ['Block Style', 'Settings', 'Content'] as const) {
            await render(tab);
            expect(container.textContent).not.toContain(
                'Social link appearance',
            );
            await render('Style');
            expect(container.textContent).toContain('Social link appearance');
        }
        await act(async () => root.unmount());
        container.remove();
    });
});
