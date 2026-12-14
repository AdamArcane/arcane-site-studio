export const revisionSources = {
    manual: 'Before your edits',
    site_proposal: 'Before a website proposal',
    page_edit: 'Before an AI page edit',
    restore: 'Before a revision restore',
};

export type RevisionEntry = {
    id: number;
    version: number;
    source: keyof typeof revisionSources | null;
    created_at: string;
};
