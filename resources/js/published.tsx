import { Render } from '@puckeditor/core';
import { createRoot } from 'react-dom/client';
import { builderConfig } from '@/builder/components';
import type { BuilderDocument } from '@/builder/components';
import { themeStyle } from '@/builder/theme';
import type { RenderDesign } from '@/builder/theme';

type PublishedPage = {
    name: string;
    navigation: { title: string; url: string; current: boolean }[];
    document: BuilderDocument;
    design: RenderDesign;
};

const root = document.getElementById('published-site');
const payload = document.getElementById('published-data')?.textContent;

if (root && payload) {
    const page: PublishedPage = JSON.parse(payload);

    createRoot(root).render(
        <div
            className="site-standalone-preview"
            style={themeStyle(page.design.theme)}
        >
            <header className="published-header">
                <a href="/" className="published-brand">
                    {page.name}
                </a>
                {page.navigation.length > 1 && (
                    <nav aria-label="Website pages">
                        {page.navigation.map((item) => (
                            <a
                                key={item.url}
                                href={item.url}
                                aria-current={item.current ? 'page' : undefined}
                            >
                                {item.title}
                            </a>
                        ))}
                    </nav>
                )}
            </header>
            <main>
                <Render
                    config={builderConfig(page.design)}
                    data={page.document}
                />
            </main>
        </div>,
    );
}
