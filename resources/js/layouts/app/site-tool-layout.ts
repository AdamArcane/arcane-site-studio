import type { SiteSummary } from '@/builder/types';
import { show } from '@/routes/sites';

export const siteToolLayout = ({ site }: { site: SiteSummary }) => ({
    site,
    headerBack: {
        href: show(site.id),
        label: site.name,
        destination: `pages for ${site.name}`,
    },
});
