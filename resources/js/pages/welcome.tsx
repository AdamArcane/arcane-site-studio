import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <main className="flex min-h-dvh flex-col bg-[#f8f5f2] text-[#292325]">
            <Head title="Website builder" />
            <header className="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-3 px-6 py-6">
                <span className="font-serif text-2xl font-semibold">
                    Arcane Sites
                </span>
                <Button
                    asChild
                    variant="outline"
                    className="border-[#d7c8c1] bg-transparent text-[#702323] hover:bg-white hover:text-[#702323]"
                >
                    <Link href={auth.user ? dashboard() : login()}>
                        {auth.user ? 'Your websites' : 'Log in'}
                    </Link>
                </Button>
            </header>
            <section className="mx-auto flex w-full max-w-6xl flex-1 flex-col items-start justify-center px-6 py-20">
                <h1 className="max-w-3xl font-serif text-6xl leading-none tracking-tight sm:text-8xl">
                    Create a website for your business.
                </h1>
                <p className="mt-6 max-w-xl text-lg">
                    Arrange sections, write your copy, and preview the site
                    before it goes live.
                </p>
                <Button
                    asChild
                    className="mt-8 bg-[#702323] text-white hover:bg-[#551919]"
                >
                    <Link href={auth.user ? dashboard() : register()}>
                        {auth.user ? 'Open dashboard' : 'Create an account'}
                    </Link>
                </Button>
            </section>
        </main>
    );
}
