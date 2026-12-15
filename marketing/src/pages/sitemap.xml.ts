import type { APIRoute } from 'astro';
import { indexable, paths } from '../site';

export const GET: APIRoute = ({ site }) => {
    const urls = indexable
        ? Object.values(paths)
              .map((path) => `<url><loc>${new URL(path, site)}</loc></url>`)
              .join('')
        : '';
    return new Response(
        `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${urls}</urlset>\n`,
        { headers: { 'Content-Type': 'application/xml; charset=UTF-8' } },
    );
};
