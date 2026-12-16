import { Link } from '@inertiajs/react';
import { Layers3, PanelsTopLeft } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { LegalLinks } from '@/components/legal-links';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';
import './auth-brand.css';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="arcane-surface arcane-auth">
            <aside className="arcane-auth-brand">
                <Link
                    href={home()}
                    className="relative z-10 inline-flex w-fit items-center gap-3 rounded-sm text-white focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white"
                >
                    <div className="grid size-10 shrink-0 place-items-center rounded-lg bg-[#fbf2ed] text-[#702323]">
                        <AppLogoIcon className="font-serif text-2xl leading-none font-semibold" />
                    </div>
                    <span className="font-serif text-2xl tracking-tight">
                        Arcane Sites
                    </span>
                </Link>
                <div className="arcane-auth-brand-content">
                    <p className="max-w-md font-serif text-[clamp(2.8rem,4.5vw,5rem)] leading-[0.98] tracking-[-0.045em]">
                        Build a website that feels like you.
                    </p>
                    <div className="arcane-auth-art" aria-hidden="true">
                        <div className="arcane-auth-window">
                            <div className="arcane-auth-window-bar">
                                <span />
                                <span />
                                <span />
                            </div>
                            <div className="arcane-auth-window-content">
                                <div className="arcane-auth-window-hero">
                                    <span />
                                    <span />
                                    <span />
                                </div>
                                <div className="arcane-auth-window-sections">
                                    <div>
                                        <span />
                                        <span />
                                    </div>
                                    <div>
                                        <span />
                                        <span />
                                    </div>
                                </div>
                            </div>
                        </div>
                        <span className="arcane-auth-art-icon arcane-auth-art-icon-top">
                            <PanelsTopLeft size={21} />
                        </span>
                        <span className="arcane-auth-art-icon arcane-auth-art-icon-bottom">
                            <Layers3 size={21} />
                        </span>
                    </div>
                </div>
            </aside>

            <main className="arcane-auth-main">
                <div className="arcane-auth-form w-full max-w-[25rem]">
                    <header className="mb-7 space-y-2">
                        <h1 className="font-serif text-[clamp(2.35rem,4vw,3.25rem)] leading-[1.05] tracking-tight wrap-anywhere">
                            {title}
                        </h1>
                        {description && (
                            <p className="text-sm leading-relaxed text-muted-foreground">
                                {description}
                            </p>
                        )}
                    </header>
                    {children}
                    <LegalLinks className="mt-8" />
                </div>
            </main>
        </div>
    );
}
