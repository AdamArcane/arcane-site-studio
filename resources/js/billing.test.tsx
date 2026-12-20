import type { ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, it, vi } from 'vitest';
import Billing from './pages/settings/billing';

vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
    }: {
        children: (state: { processing: boolean }) => ReactNode;
    }) => <form>{children({ processing: false })}</form>,
    Head: () => null,
    usePage: () => ({ props: { errors: {}, legalPages: false } }),
    usePoll: () => ({ stop: () => {} }),
}));
vi.mock('@/routes', () => ({ terms: { url: () => '/terms' } }));
vi.mock('@/routes/billing', () => ({
    cancel: { form: () => ({}) },
    checkout: { form: () => ({}) },
    edit: () => '/settings/billing',
    portal: { form: () => ({}) },
}));

const free = {
    id: 1,
    name: 'Free site',
    suspended: false,
    included: false,
    subscription: null,
    ninjaStatus: null,
    ninjaInterval: null,
    ninjaCanCancel: false,
    ninjaNeedsReview: false,
    usage: null,
};
const cancelled = {
    ...free,
    id: 2,
    name: 'Cancelled site',
    subscription: {
        interval: 'monthly' as const,
        pastDue: false,
        endsAt: '2027-01-14T00:00:00Z',
    },
};

function render(websites: Parameters<typeof Billing>[0]['websites']) {
    return renderToStaticMarkup(
        <Billing
            prices={{ monthly: { amount: 1000, currency: 'usd' } }}
            provider="stripe"
            canManage
            checkout={null}
            websites={websites}
        />,
    );
}

it('shows the renewal terms only while a website can be bought', () => {
    const terms = 'Plus renews automatically until you cancel it.';

    expect(render([cancelled, free])).toContain(terms);

    for (const website of [
        cancelled,
        { ...free, included: true },
        { ...free, suspended: true },
    ]) {
        expect(render([website])).not.toContain(terms);
    }
});
