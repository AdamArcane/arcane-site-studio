import { Head, Link, usePage } from '@inertiajs/react';
import { LegalLinks } from '@/components/legal-links';
import { ArrowRight } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, register } from '@/routes';
import '@/components/workspace-page.css';

export default function Welcome({ sourceUrl }: { sourceUrl?: string | null }) {
    const { auth, registrationEnabled } = usePage().props;
    const canRegister = auth.user || registrationEnabled;

    return (
        <main className="arcane-surface workspace-page flex min-h-dvh flex-col">
            <Head title="Website builder" />
            <header className="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-3 px-5 py-5 sm:px-8 lg:px-10">
                <Link
                    href={home()}
                    className="inline-flex items-center gap-3 rounded-sm focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
                >
                    <span className="grid size-9 place-items-center rounded-lg bg-primary text-primary-foreground">
                        <AppLogoIcon className="font-serif text-2xl leading-none font-semibold" />
                    </span>
                    <span className="font-serif text-2xl tracking-tight">
                        Arcane Sites
                    </span>
                </Link>
                <Button asChild variant="outline">
                    <Link href={auth.user ? dashboard() : login()}>
                        {auth.user ? 'Your websites' : 'Log in'}
                    </Link>
                </Button>
            </header>
            <section className="mx-auto flex w-full max-w-7xl flex-1 items-start px-5 pb-8 sm:px-8 lg:px-10">
                <div className="workspace-banner flex min-h-[min(35rem,72svh)] w-full flex-col items-start justify-center gap-6 py-10 sm:gap-7 sm:py-16">
                    <h1 className="max-w-3xl font-serif text-[clamp(3rem,7vw,7rem)] leading-none tracking-[-0.05em]">
                        Create a website that feels like you.
                    </h1>
                    <p className="workspace-header-detail max-w-xl text-base leading-relaxed sm:text-lg">
                        Arrange sections, write your copy, and preview the site
                        before it goes live.
                    </p>
                    <Button
                        asChild
                        className="h-11 bg-[#fae4da] text-[#59212c] hover:bg-[#fff2e9]"
                    >
                        <Link
                            href={
                                auth.user
                                    ? dashboard()
                                    : canRegister
                                      ? register()
                                      : login()
                            }
                        >
                            {auth.user
                                ? 'Open dashboard'
                                : canRegister
                                  ? 'Create an account'
                                  : 'Log in'}
                            <ArrowRight aria-hidden="true" />
                        </Link>
                    </Button>
                </div>
            </section>
            {sourceUrl && (
                <a className="mx-auto text-sm underline" href={sourceUrl}>
                    View source on GitHub
                </a>
            )}
            <LegalLinks className="py-6" />
        </main>
    );
}
