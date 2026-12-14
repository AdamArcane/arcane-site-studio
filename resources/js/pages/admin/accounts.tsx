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
import { Pagination } from '@/builder/pagination';
import type { Paginated } from '@/builder/types';
import { accounts as accountsRoute, websites } from '@/routes/admin';
import { suspension } from '@/routes/admin/accounts';

type Account = {
    id: number;
    name: string;
    email: string;
    verified: boolean;
    is_admin: boolean;
    suspended: boolean;
    created_at: string | null;
    sites_count: number;
    tokens: number;
};

type Props = { search: string; accounts: Paginated<Account> };

export default function AdminAccounts({ search, accounts }: Props) {
    return (
        <WorkspacePage>
            <Head title="Accounts · Admin" />
            <WorkspaceHeader title="Accounts" />
            <AdminSearch
                action={accountsRoute.url()}
                label="Search name or email"
                value={search}
            />
            <AdminList<Account>
                label="Accounts"
                rows={accounts.data}
                rowKey={(account) => account.id}
                empty={
                    search
                        ? 'No accounts match that search.'
                        : 'No accounts to show.'
                }
                columns={[
                    {
                        header: 'Account',
                        cell: (account) => (
                            <>
                                <span className="font-medium">
                                    {account.name}
                                </span>
                                {account.is_admin && (
                                    <Badge variant="secondary" className="ml-2">
                                        Admin
                                    </Badge>
                                )}
                                {account.suspended && (
                                    <Badge
                                        variant="destructive"
                                        className="ml-2"
                                    >
                                        Suspended
                                    </Badge>
                                )}
                                <span className="block font-normal text-muted-foreground">
                                    {account.email}
                                </span>
                            </>
                        ),
                    },
                    {
                        header: 'Email',
                        cell: (account) =>
                            account.verified ? 'Verified' : 'Unverified',
                    },
                    {
                        header: 'Joined',
                        cell: (account) => formatDate(account.created_at),
                    },
                    {
                        header: 'Websites',
                        numeric: true,
                        cell: (account) => (
                            <Link
                                href={websites({
                                    query: { account: account.id },
                                })}
                                className="underline underline-offset-4"
                                aria-label={`${account.sites_count} websites owned by ${account.email}`}
                            >
                                {formatNumber(account.sites_count)}
                            </Link>
                        ),
                    },
                    {
                        header: 'AI tokens',
                        numeric: true,
                        cell: (account) => formatNumber(account.tokens),
                    },
                    {
                        header: 'Access',
                        cell: (account) =>
                            account.is_admin ? (
                                <span className="text-muted-foreground">
                                    Admin
                                </span>
                            ) : (
                                <div className="flex justify-end md:justify-start">
                                    <SuspensionButton
                                        form={suspension.form(account.id)}
                                        suspended={account.suspended}
                                        name={account.email}
                                        warning="They are signed out and all their websites go offline."
                                    />
                                </div>
                            ),
                    },
                ]}
            />
            <Pagination {...accounts} />
        </WorkspacePage>
    );
}
