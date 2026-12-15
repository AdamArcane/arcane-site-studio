import { Head } from '@inertiajs/react';
import { ChevronDown, Inbox, Mail, Trash2 } from 'lucide-react';
import { Pagination } from '@/builder/pagination';
import type { Paginated, SiteSummary } from '@/builder/types';
import { confirmVisit } from '@/components/confirm-visit';
import { ContactNotifications } from '@/components/contact-notifications';
import type { NotificationSettings } from '@/components/contact-notifications';
import { Button } from '@/components/ui/button';
import { destroy } from '@/routes/contact-inbox';

import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';

type Props = {
    site: SiteSummary;
    notifications: NotificationSettings;
    submissions: Paginated<{
        id: number;
        page_title: string;
        form_heading: string;
        name: string;
        email: string;
        message: string;
        created_at: string;
    }>;
};

export default function ContactInbox({
    site,
    notifications,
    submissions,
}: Props) {
    return (
        <WorkspacePage>
            <Head title={`Contact inbox · ${site.name}`} />
            <WorkspaceHeader title="Contact inbox" />
            <ContactNotifications siteId={site.id} settings={notifications} />
            {submissions.data.length ? (
                <ul className="space-y-3">
                    {submissions.data.map((item) => (
                        <li
                            key={item.id}
                            className="rounded-xl border bg-card p-4 wrap-anywhere"
                        >
                            <details className="workspace-disclosure">
                                <summary className="flex cursor-pointer items-start gap-3 [&::-webkit-details-marker]:hidden">
                                    <span
                                        className="workspace-icon grid size-9 shrink-0 place-items-center rounded-lg"
                                        aria-hidden="true"
                                    >
                                        <Mail size={17} />
                                    </span>
                                    <span className="grid min-w-0 flex-1 gap-1">
                                        <span className="font-serif text-xl leading-tight tracking-tight">
                                            {item.name}
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            {item.page_title} ·{' '}
                                            {new Date(
                                                item.created_at,
                                            ).toLocaleString()}
                                        </span>
                                    </span>
                                    <ChevronDown
                                        size={16}
                                        className="mt-2 shrink-0 text-primary"
                                        aria-hidden="true"
                                    />
                                </summary>
                                <p className="mt-4 border-t pt-4 text-sm">
                                    {item.email}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {item.form_heading}
                                </p>
                                <p className="mt-4 whitespace-pre-wrap">
                                    {item.message}
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="mt-4 text-destructive hover:text-destructive"
                                    aria-label={`Delete message from ${item.name}`}
                                    onClick={() =>
                                        confirmVisit(
                                            `Permanently delete the message from ${item.name}?`,
                                            destroy({
                                                site: site.id,
                                                contactSubmission: item.id,
                                            }),
                                        )
                                    }
                                >
                                    <Trash2 aria-hidden="true" />
                                    Delete
                                </Button>
                            </details>
                        </li>
                    ))}
                </ul>
            ) : (
                <div className="grid justify-items-center gap-3 rounded-xl border border-dashed bg-card p-8 text-center">
                    <span
                        className="workspace-icon grid size-11 place-items-center rounded-lg"
                        aria-hidden="true"
                    >
                        <Inbox size={21} />
                    </span>
                    <p className="text-sm text-muted-foreground">
                        Messages sent through your published contact forms will
                        appear here.
                    </p>
                </div>
            )}
            <Pagination {...submissions} />
        </WorkspacePage>
    );
}

ContactInbox.layout = siteToolLayout;
