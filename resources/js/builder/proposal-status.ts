export const proposalStatus = {
    queued: 'Queued',
    generating: 'Generating',
    ready: 'Ready for review',
    failed: 'Generation failed',
    applied: 'Applied',
};

export type ProposalStatus = keyof typeof proposalStatus;
