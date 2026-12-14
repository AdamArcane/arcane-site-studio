import { Head, Link } from '@inertiajs/react';
import {
    AdminList,
    AdminSearch,
    formatDate,
    formatNumber,
} from '@/components/admin-list';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { Pagination } from '@/builder/pagination';
import type { Paginated } from '@/builder/types';
import { accounts, websites as websitesRoute } from '@/routes/admin';

type Website = {
    id: number;
    name: string;
    owner: string;
    subdomain: string | null;
    url: string | null;
    published: boolean;
    last_published_at: string | null;
    created_at: string;
    tokens: number;
};

type Props = {
    search: string;
    account: { id: number; email: string } | null;
    websites: Paginated<Website>;
};

export default function AdminWebsites({ search, account, websites }: Props) {
    return (
        <WorkspacePage>
            <Head title="All websites · Admin" />
            <WorkspaceHeader
                title="All websites"
                back={
                    account
                        ? { href: accounts(), label: 'Accounts' }
                        : undefined
                }
            >
                {account && (
                    <p>
                        Owned by {account.email}.{' '}
                        <Link href={websitesRoute()} className="underline">
                            Show all
                        </Link>
                    </p>
                )}
            </WorkspaceHeader>
            <AdminSearch
                action={websitesRoute.url()}
                label="Search name, address or owner"
                value={search}
                account={account?.id}
            />
            <AdminList<Website>
                label="Websites"
                rows={websites.data}
                rowKey={(site) => site.id}
                empty={
                    search
                        ? 'No websites match that search.'
                        : 'No websites yet.'
                }
                columns={[
                    {
                        header: 'Website',
                        cell: (site) => (
                            <>
                                <span className="font-medium">{site.name}</span>
                                <span className="block font-normal text-muted-foreground">
                                    {site.owner}
                                </span>
                            </>
                        ),
                    },
                    {
                        header: 'Address',
                        cell: (site) =>
                            site.url ? (
                                <a
                                    href={site.url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="underline underline-offset-4"
                                >
                                    {site.subdomain}
                                    <span className="sr-only">
                                        {' '}
                                        (opens in a new tab)
                                    </span>
                                </a>
                            ) : (
                                (site.subdomain ?? 'None')
                            ),
                    },
                    {
                        header: 'Status',
                        cell: (site) =>
                            site.published ? 'Published' : 'Unpublished',
                    },
                    {
                        header: 'Last publish',
                        cell: (site) => formatDate(site.last_published_at),
                    },
                    {
                        header: 'Created',
                        cell: (site) => formatDate(site.created_at),
                    },
                    {
                        header: 'AI tokens',
                        numeric: true,
                        cell: (site) => formatNumber(site.tokens),
                    },
                ]}
            />
            <Pagination {...websites} />
        </WorkspacePage>
    );
}
