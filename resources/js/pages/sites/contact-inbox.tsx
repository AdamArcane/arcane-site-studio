import { Head, Link } from '@inertiajs/react';
import { Pagination } from '@/builder/pagination';
import type { Paginated, SiteSummary } from '@/builder/types';
import { show } from '@/routes/sites';

type Props = {
    site: SiteSummary;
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

export default function ContactInbox({ site, submissions }: Props) {
    return (
        <main className="mx-auto w-full max-w-4xl space-y-6 p-5 sm:p-10">
            <Head title={`Contact inbox · ${site.name}`} />
            <header className="space-y-3">
                <Link
                    href={show(site.id)}
                    className="text-sm text-muted-foreground underline"
                >
                    {site.name}
                </Link>
                <h1 className="font-serif text-4xl tracking-tight">
                    Contact inbox
                </h1>
            </header>
            {submissions.data.length ? (
                <ul className="space-y-3">
                    {submissions.data.map((item) => (
                        <li
                            key={item.id}
                            className="rounded-xl border bg-card p-4 wrap-anywhere"
                        >
                            <details>
                                <summary className="cursor-pointer">
                                    <span className="font-semibold">
                                        {item.name}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {' '}
                                        · {item.page_title} ·{' '}
                                        {new Date(
                                            item.created_at,
                                        ).toLocaleString()}
                                    </span>
                                </summary>
                                <p className="mt-3 text-sm">{item.email}</p>
                                <p className="text-sm text-muted-foreground">
                                    {item.form_heading}
                                </p>
                                <p className="mt-4 whitespace-pre-wrap">
                                    {item.message}
                                </p>
                            </details>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm text-muted-foreground">
                    Messages sent through your published contact forms will
                    appear here.
                </p>
            )}
            <Pagination {...submissions} />
        </main>
    );
}
