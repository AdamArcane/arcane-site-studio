import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';

const CAMPAIGN_KEYS = [
    'utm_source',
    'utm_medium',
    'utm_campaign',
    'utm_content',
    'utm_term',
];

/**
 * What a page view reports. The address is the fixed path plus campaign tags,
 * and the referrer is only another site's origin, so no token or email address
 * from a query string or an earlier page reaches the analytics server.
 */
export function pageViewAddress(
    path: string,
    search: string,
    referrer: string,
    origin: string,
): { url: string; referrer: string } {
    const query = new URLSearchParams(search);
    const campaign = new URLSearchParams();

    for (const key of CAMPAIGN_KEYS) {
        const value = query.get(key);

        if (value) {
            campaign.set(key, value);
        }
    }

    const from = URL.canParse(referrer) ? new URL(referrer).origin : origin;

    return {
        url: campaign.size > 0 ? `${path}?${campaign}` : path,
        referrer: from === origin ? '' : from,
    };
}

/**
 * Reports that an account was created, as an event with no account details.
 * The script is already loaded by the sign-up page view.
 */
export function trackSignUp(): void {
    window.umami?.track((defaults) => ({
        ...defaults,
        name: 'signup-completed',
        url: '/register',
        referrer: '',
    }));
}

/**
 * Reports one view of this page to the operator's Umami, when configured.
 * Automatic tracking stays off: the script remains loaded after Inertia moves
 * to a signed-in page, and must not report those.
 */
export function useUmamiPageView(path: '/login' | '/register'): void {
    const { umami } = usePage().props;
    const scriptUrl = umami?.scriptUrl;
    const websiteId = umami?.websiteId;

    useEffect(() => {
        if (!scriptUrl || !websiteId) {
            return;
        }

        const send = () =>
            window.umami?.track((defaults) => ({
                ...defaults,
                ...pageViewAddress(
                    path,
                    window.location.search,
                    document.referrer,
                    window.location.origin,
                ),
            }));

        if (window.umami) {
            send();

            return;
        }

        let script = document.querySelector<HTMLScriptElement>(
            'script[data-website-id]',
        );

        if (!script) {
            script = document.createElement('script');
            script.src = scriptUrl;
            script.defer = true;
            script.dataset.websiteId = websiteId;
            script.dataset.autoTrack = 'false';
            document.head.appendChild(script);
        }

        script.addEventListener('load', send, { once: true });

        return () => script.removeEventListener('load', send);
    }, [path, scriptUrl, websiteId]);
}
