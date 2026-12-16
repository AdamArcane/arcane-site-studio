import { createRoot, hydrateRoot } from 'react-dom/client';
import { PublishedPage } from './published-page';
import type { PublishedPageData } from './published-page';

const root = document.getElementById('published-site');
const payload = document.getElementById('published-data')?.textContent;

if (root && payload) {
    const page: PublishedPageData = JSON.parse(payload);
    const content = <PublishedPage page={page} />;

    // Without a server renderer the element arrives empty.
    if (root.hasChildNodes()) {
        hydrateRoot(root, content);
    } else {
        createRoot(root).render(content);
    }
}
