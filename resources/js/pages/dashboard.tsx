import { Form, Head, Link } from '@inertiajs/react';
import { ArrowUpRight, LayoutTemplate } from 'lucide-react';
import { Pagination } from '@/builder/pagination';
import type { Paginated, SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { show, store } from '@/routes/sites';

type Props = { sites: Paginated<SiteSummary & { pages_count: number }> };

export default function Dashboard({ sites }: Props) {
    return (
        <main className="mx-auto w-full max-w-6xl space-y-8 p-5 sm:p-10">
            <Head title="Your websites" />
            <header className="border-b pb-8">
                <h1 className="font-serif text-4xl tracking-tight sm:text-5xl">
                    Your websites
                </h1>
            </header>
            <Form {...store.form()} className="max-w-lg space-y-2">
                {({ errors, processing }) => (
                    <>
                        <Label htmlFor="site-name">Website name</Label>
                        <div className="flex flex-wrap gap-2 sm:flex-nowrap">
                            <Input
                                id="site-name"
                                name="name"
                                placeholder="e.g. Studio North"
                                maxLength={120}
                                required
                            />
                            <Button disabled={processing}>
                                Create website
                            </Button>
                        </div>
                        <InputError message={errors.name} />
                    </>
                )}
            </Form>
            {sites.data.length ? (
                <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {sites.data.map((site) => (
                        <li key={site.id}>
                            <Link
                                href={show(site.id)}
                                className="group block h-full overflow-hidden rounded-xl border bg-card focus-visible:outline-2 focus-visible:outline-ring"
                            >
                                <div className="grid h-32 place-items-center bg-[#f5efed] text-[#702323]">
                                    <LayoutTemplate size={32} aria-hidden />
                                </div>
                                <div className="flex items-center justify-between gap-3 p-5">
                                    <div className="min-w-0">
                                        <h2 className="truncate font-semibold">
                                            {site.name}
                                        </h2>
                                        <p className="text-sm text-muted-foreground">
                                            {site.pages_count}{' '}
                                            {site.pages_count === 1
                                                ? 'page'
                                                : 'pages'}
                                        </p>
                                    </div>
                                    <ArrowUpRight size={18} aria-hidden />
                                </div>
                            </Link>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="rounded-xl border border-dashed p-8 text-sm text-muted-foreground">
                    Create your first website to start editing its homepage.
                </p>
            )}
            <Pagination {...sites} />
        </main>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Your websites', href: dashboard() }],
};
