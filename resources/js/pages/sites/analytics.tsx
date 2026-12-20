import { Head, Link, router } from '@inertiajs/react';
import { ChartColumn, ExternalLink } from 'lucide-react';
import type { SiteSummary } from '@/builder/types';
import { Button } from '@/components/ui/button';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { cn } from '@/lib/utils';
import { edit as billing } from '@/routes/billing';
import { show } from '@/routes/site-analytics';
import { index as publishing } from '@/routes/publications';

type Day = { day: string; views: number; visitors: number };
type Row = { value: string; views: number };

type Props = {
    site: SiteSummary;
    enabled: boolean;
    range: number;
    ranges: number[];
    longer: boolean;
    published: boolean;
    address: string | null;
    report: {
        days: Day[];
        views: number;
        visitors: number;
        pages: Row[];
        referrers: Row[];
        direct: number;
    } | null;
};

const number = new Intl.NumberFormat();

function label(days: number) {
    return days === 365 ? 'Last 12 months' : `Last ${days} days`;
}

function date(day: string, options: Intl.DateTimeFormatOptions) {
    return new Date(`${day}T00:00:00Z`).toLocaleDateString(undefined, {
        timeZone: 'UTC',
        ...options,
    });
}

/** Long ranges show a bar for each week so the bars stay readable. */
function bars(days: Day[]) {
    const size = days.length > 90 ? 7 : 1;
    const groups: { start: string; end: string; views: number }[] = [];

    for (let i = 0; i < days.length; i += size) {
        const chunk = days.slice(i, i + size);
        groups.push({
            start: chunk[0].day,
            end: chunk[chunk.length - 1].day,
            views: chunk.reduce((sum, day) => sum + day.views, 0),
        });
    }

    return groups;
}

export default function Analytics({
    site,
    enabled,
    range,
    ranges,
    longer,
    published,
    address,
    report,
}: Props) {
    return (
        <WorkspacePage>
            <Head title={`Analytics · ${site.name}`} />
            <WorkspaceHeader title="Analytics">
                <p className="text-sm">
                    Visits to your published website, counted without cookies or
                    tracking scripts.
                </p>
            </WorkspaceHeader>

            {!enabled || !report ? (
                <Notice>
                    Visit counting is turned off on this installation.
                </Notice>
            ) : (
                <>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div
                            role="group"
                            aria-label="Time range"
                            className="inline-flex rounded-lg border bg-card p-1"
                        >
                            {ranges.map((days) => (
                                <Button
                                    key={days}
                                    type="button"
                                    size="sm"
                                    variant={
                                        days === range ? 'default' : 'ghost'
                                    }
                                    aria-pressed={days === range}
                                    onClick={() =>
                                        router.get(
                                            show.url(site.id),
                                            { range: days },
                                            {
                                                preserveScroll: true,
                                                preserveState: true,
                                                only: ['range', 'report'],
                                            },
                                        )
                                    }
                                >
                                    {days === 365
                                        ? '12 months'
                                        : `${days} days`}
                                </Button>
                            ))}
                        </div>
                        {longer && (
                            <p className="text-sm text-muted-foreground">
                                <Link
                                    href={billing()}
                                    className="font-medium text-primary underline-offset-4 hover:underline"
                                >
                                    Plus
                                </Link>{' '}
                                keeps and shows a longer history.
                            </p>
                        )}
                    </div>

                    {report.views === 0 ? (
                        <Empty
                            siteId={site.id}
                            published={published}
                            address={address}
                        />
                    ) : (
                        <Report report={report} range={range} />
                    )}
                </>
            )}

            <p className="max-w-3xl text-sm text-muted-foreground">
                Each page view is counted when a page is opened. Visitors are
                told apart for a single day by a hash that is deleted after a
                day, so someone who returns on another day counts again. No
                cookies are set, and no address, browser detail, or page path
                beyond your own is stored. Search engines, link previews, and
                other bots are left out. Days follow UTC.
            </p>
        </WorkspacePage>
    );
}

function Notice({ children }: { children: React.ReactNode }) {
    return (
        <div className="rounded-xl border bg-card p-5 text-sm">{children}</div>
    );
}

function Empty({
    siteId,
    published,
    address,
}: {
    siteId: number;
    published: boolean;
    address: string | null;
}) {
    return (
        <div className="grid justify-items-start gap-3 rounded-xl border bg-card p-6">
            <span
                className="workspace-icon grid size-10 place-items-center rounded-lg"
                aria-hidden="true"
            >
                <ChartColumn size={18} />
            </span>
            <h2 className="font-serif text-2xl tracking-tight">
                No visits yet
            </h2>
            {published ? (
                <>
                    <p className="max-w-xl text-sm text-muted-foreground">
                        Visits appear here shortly after someone opens your
                        website. Your own visits count too.
                    </p>
                    {address && (
                        <Button asChild variant="outline" size="sm">
                            <a href={address} target="_blank" rel="noreferrer">
                                <ExternalLink size={14} aria-hidden="true" />
                                Open your website
                            </a>
                        </Button>
                    )}
                </>
            ) : (
                <>
                    <p className="max-w-xl text-sm text-muted-foreground">
                        Only published pages are counted. Publish your website
                        to start seeing visits.
                    </p>
                    <Button asChild size="sm">
                        <Link href={publishing(siteId)}>Go to Publishing</Link>
                    </Button>
                </>
            )}
        </div>
    );
}

function Report({
    report,
    range,
}: {
    report: NonNullable<Props['report']>;
    range: number;
}) {
    const groups = bars(report.days);
    const peak = Math.max(1, ...groups.map((group) => group.views));
    const weekly = report.days.length > 90;

    return (
        <div className="grid min-w-0 grid-cols-1 gap-6">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <Stat
                    title="Page views"
                    value={report.views}
                    note={label(range)}
                />
                <Stat
                    title="Visitors"
                    value={report.visitors}
                    note="Each visitor counts once a day"
                />
            </div>

            <section
                aria-labelledby="views-heading"
                className="rounded-xl border bg-card p-5"
            >
                <h2
                    id="views-heading"
                    className="font-serif text-xl tracking-tight"
                >
                    Page views {weekly ? 'by week' : 'by day'}
                </h2>
                <div
                    role="img"
                    aria-label={`${number.format(report.views)} page views, ${label(range).toLowerCase()}. The busiest ${weekly ? 'week' : 'day'} had ${number.format(peak)}.`}
                    className="mt-4 flex h-40 items-end gap-px"
                >
                    {groups.map((group) => (
                        <div
                            key={group.start}
                            title={`${weekly ? `${date(group.start, { month: 'short', day: 'numeric' })} – ${date(group.end, { month: 'short', day: 'numeric' })}` : date(group.start, { weekday: 'short', month: 'short', day: 'numeric' })}: ${number.format(group.views)} ${group.views === 1 ? 'view' : 'views'}`}
                            className="flex h-full min-w-px flex-1 items-end"
                        >
                            <div
                                className={cn(
                                    'w-full rounded-t-sm bg-primary',
                                    group.views === 0 && 'bg-border',
                                )}
                                style={{
                                    height:
                                        group.views === 0
                                            ? '2px'
                                            : `${Math.max(3, (group.views / peak) * 100)}%`,
                                }}
                            />
                        </div>
                    ))}
                </div>
                <div className="mt-2 flex justify-between text-xs text-muted-foreground">
                    <span>
                        {date(report.days[0].day, {
                            month: 'short',
                            day: 'numeric',
                        })}
                    </span>
                    <span>
                        {date(report.days[report.days.length - 1].day, {
                            month: 'short',
                            day: 'numeric',
                        })}
                    </span>
                </div>
                <table className="sr-only">
                    <caption>Page views by {weekly ? 'week' : 'day'}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{weekly ? 'Week of' : 'Day'}</th>
                            <th scope="col">Views</th>
                        </tr>
                    </thead>
                    <tbody>
                        {groups.map((group) => (
                            <tr key={group.start}>
                                <th scope="row">{group.start}</th>
                                <td>{group.views}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </section>

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <Ranking
                    title="Top pages"
                    rows={report.pages}
                    total={report.views}
                />
                <Ranking
                    title="Where visitors came from"
                    rows={[
                        ...report.referrers.map((row) => ({
                            ...row,
                            value:
                                row.value === 'other'
                                    ? 'Other websites'
                                    : row.value,
                        })),
                        ...(report.direct > 0
                            ? [
                                  {
                                      value: 'Direct or unknown',
                                      views: report.direct,
                                  },
                              ]
                            : []),
                    ].sort((a, b) => b.views - a.views)}
                    total={report.views}
                />
            </div>
        </div>
    );
}

function Stat({
    title,
    value,
    note,
}: {
    title: string;
    value: number;
    note: string;
}) {
    return (
        <div className="rounded-xl border bg-card p-5">
            <p className="text-sm text-muted-foreground">{title}</p>
            <p className="mt-1 font-serif text-5xl tracking-tight tabular-nums">
                {number.format(value)}
            </p>
            <p className="mt-1 text-xs text-muted-foreground">{note}</p>
        </div>
    );
}

function Ranking({
    title,
    rows,
    total,
}: {
    title: string;
    rows: Row[];
    total: number;
}) {
    return (
        <section className="min-w-0 rounded-xl border bg-card p-5">
            <h2 className="font-serif text-xl tracking-tight">{title}</h2>
            {rows.length === 0 ? (
                <p className="mt-3 text-sm text-muted-foreground">
                    Nothing to show yet.
                </p>
            ) : (
                <ol className="mt-3 grid grid-cols-1 gap-3">
                    {rows.map((row) => (
                        <li key={row.value} className="grid min-w-0 gap-1">
                            <div className="flex min-w-0 items-baseline justify-between gap-3 text-sm">
                                <span
                                    className="min-w-0 truncate"
                                    title={row.value}
                                >
                                    {row.value}
                                </span>
                                <span className="shrink-0 text-muted-foreground tabular-nums">
                                    {number.format(row.views)}
                                </span>
                            </div>
                            <div
                                className="h-1.5 overflow-hidden rounded-full bg-muted"
                                aria-hidden="true"
                            >
                                <div
                                    className="h-full rounded-full bg-primary"
                                    style={{
                                        width: `${Math.max(2, (row.views / Math.max(1, total)) * 100)}%`,
                                    }}
                                />
                            </div>
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}

Analytics.layout = siteToolLayout;
