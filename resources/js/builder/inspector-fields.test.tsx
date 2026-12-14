// @vitest-environment happy-dom
import { Puck } from '@puckeditor/core';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, it, vi } from 'vitest';
import type { BuilderDocument } from './components';
import { editorConfig } from './inspector-fields';

it('edits the existing appearance and presentation props through native field tabs', async () => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    const config = editorConfig({
        theme: {
            accent: '#702323',
            surface: '#ffffff',
            headingFont: 'serif',
            bodyFont: 'sans',
        },
        images: [],
    });
    const data: BuilderDocument = {
        root: { props: {} },
        content: [{ type: 'SocialLinks', props: { id: 'social', items: [] } }],
    };
    const onChange = vi.fn<(value: BuilderDocument) => void>();

    async function click(selector: string, name: string) {
        const control = await vi.waitFor(() => {
            const control = Array.from(
                container.querySelectorAll<HTMLButtonElement>(selector),
            ).find(
                (button) =>
                    (button.getAttribute('aria-label') ??
                        button.textContent?.trim()) === name,
            );
            if (!control) {
                throw new Error(`Missing inspector control: ${name}`);
            }
            return control;
        });
        await act(async () => control.click());
    }

    try {
        await act(async () => {
            root.render(
                <Puck
                    config={config}
                    data={data}
                    ui={{
                        itemSelector: { index: 0, zone: 'root:default-zone' },
                    }}
                    onChange={onChange}
                >
                    <Puck.Fields />
                </Puck>,
            );
        });

        await click('[role="tab"]', 'Style');
        await click('button', 'Solid');
        await vi.waitFor(() =>
            expect(onChange.mock.lastCall?.[0].content[0].props).toMatchObject({
                buttonStyle: 'solid',
            }),
        );

        await click('[role="tab"]', 'Block Style');
        expect(container.textContent).not.toContain('Social link appearance');
        await click('button', 'Align left');
        await vi.waitFor(() =>
            expect(onChange.mock.lastCall?.[0].content[0].props).toMatchObject({
                presentation: { alignment: 'left' },
            }),
        );

        await click('[role="tab"]', 'Settings');
        await click('button', 'Mobile');
        await vi.waitFor(() =>
            expect(onChange.mock.lastCall?.[0].content[0].props).toMatchObject({
                buttonStyle: 'solid',
                presentation: { alignment: 'left', visibility: 'desktop' },
            }),
        );
    } finally {
        await act(async () => root.unmount());
        container.remove();
        vi.unstubAllGlobals();
    }
});
