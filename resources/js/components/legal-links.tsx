import { usePage } from '@inertiajs/react';
import { privacy, terms } from '@/routes';

/** Shown only when the operator has published terms and a privacy policy. */
export function LegalLinks({ className = '' }: { className?: string }) {
    const { component, props } = usePage();

    // The sign-up form already names both documents beside its button.
    if (!props.legalPages || component === 'auth/register') {
        return null;
    }

    // Plain links: these are server-rendered documents outside the app shell.
    return (
        <nav
            aria-label="Legal"
            className={`flex justify-center gap-4 text-xs text-muted-foreground ${className}`}
        >
            <a href={terms.url()} className="underline underline-offset-4">
                Terms of Service
            </a>
            <a href={privacy.url()} className="underline underline-offset-4">
                Privacy Policy
            </a>
        </nav>
    );
}
