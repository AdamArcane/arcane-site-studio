import type { SVGProps } from 'react';

// Keep the paths in step with resources/brand/mark.svg.
export default function AppLogoIcon(props: SVGProps<SVGSVGElement>) {
    return (
        <svg
            width="1em"
            height="1em"
            viewBox="-134 -154 288 288"
            fill="currentColor"
            {...props}
            aria-hidden="true"
        >
            <path d="M-130,-130H-10V-10H-130Z M-130,10H-10V130H-130Z M10,10H130V130H10Z" />
            <path d="M-3.6,-27.6L58.7,-89.8L24.7,-123.7L150.6,-150.6L123.7,-24.7L89.8,-58.7L27.6,3.6Z" />
        </svg>
    );
}
