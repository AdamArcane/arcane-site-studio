export type SiteSummary = { id: number; name: string };
export type PageSummary = { id: number; title: string; slug: string };
export type SavedPage = PageSummary & { draft_version: number };
export type Paginated<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
};
