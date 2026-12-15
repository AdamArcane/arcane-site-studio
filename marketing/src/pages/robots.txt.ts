import type { APIRoute } from 'astro';
import { indexable } from '../site';

export const GET: APIRoute = ({ site }) =>
    new Response(
        indexable
            ? `User-agent: *\nDisallow:\nSitemap: ${new URL('/sitemap.xml', site)}\n`
            : 'User-agent: *\nDisallow:\n',
        {
            headers: { 'Content-Type': 'text/plain; charset=UTF-8' },
        },
    );
