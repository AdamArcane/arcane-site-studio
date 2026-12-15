import { Head, Link } from '@inertiajs/react';
import {
    AdminList,
    AdminSearch,
    formatDate,
    formatNumber,
} from '@/components/admin-list';
import { SuspensionButton } from '@/components/suspension-button';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/builder/pagination';
import type { Paginated } from '@/builder/types';
import { accounts, websites as websitesRoute } from '@/routes/admin';
import { customDomains as domains, suspension } from '@/routes/admin/websites';

type Website = {
    id: number;
    name: string;
    owner: string;
    subdomain: string | null;
    url: string | null;
    published: boolean;
    suspended: boolean;
    owner_suspended: boolean;
    last_published_at: string | null;
    created_at: string;
    tokens: number;
    custom_domains: boolean;
    paid: boolean;
    hostname: string | null;
};

type Props = {
    search: string;
    account: { id: number; email: string } | null;
    websites: Paginated<Website>;
    customDomains: boolean;
};

const Status = ({ children }: { children: string }) => (
    <Badge variant="destructive">{children}</Badge>
);

export default function AdminWebsites({
    search,
    account,
    websites,
    customDomains,
}: Props) {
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
                        cell: (site) => {
                            if (site.suspended) {
                                return <Status>Suspended</Status>;
                            }
                            if (site.owner_suspended) {
                                return <Status>Owner suspended</Status>;
                            }
                            return site.published ? 'Published' : 'Unpublished';
                        },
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
                    {
                        header: 'Access',
                        cell: (site) => (
                            <div className="flex flex-col items-end gap-2 md:items-start">
                                <SuspensionButton
                                    form={suspension.form(site.id)}
                                    suspended={site.suspended}
                                    name={site.name}
                                    warning="It goes offline and cannot be published until reinstated."
                                />
                                {customDomains && (
                                    <Button asChild variant="outline" size="sm">
                                        <Link
                                            href={domains(site.id)}
                                            data={{
                                                enabled: !site.custom_domains,
                                            }}
                                            as="button"
                                            preserveScroll
                                            aria-label={`${site.custom_domains ? 'Remove the Plus grant from' : 'Grant Plus to'} ${site.name}`}
                                        >
                                            {site.custom_domains
                                                ? 'Remove Plus'
                                                : 'Grant Plus'}
                                        </Link>
                                    </Button>
                                )}
                                {site.paid && (
                                    <Badge variant="secondary">
                                        Paying for Plus
                                    </Badge>
                                )}
                                {site.hostname && (
                                    <span className="wrap-anywhere text-muted-foreground">
                                        {site.hostname}
                                    </span>
                                )}
                            </div>
                        ),
                    },
                ]}
            />
            <Pagination {...websites} />
        </WorkspacePage>
    );
}
