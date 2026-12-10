import type { HTMLAttributes } from 'react';

export default function AppLogoIcon(props: HTMLAttributes<HTMLSpanElement>) {
    return (
        <span {...props} aria-hidden="true">
            A
        </span>
    );
}
