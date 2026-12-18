import type { CustomField } from '@puckeditor/core';
import type { ReactNode } from 'react';

/** Small wireframes: filled shapes are pictures, bars are text. */
const frame = (
    <rect
        x="1"
        y="1"
        width="62"
        height="38"
        rx="4"
        fill="none"
        stroke="currentColor"
        strokeOpacity="0.35"
    />
);

function Wireframe({ children }: { children: ReactNode }) {
    return (
        <svg
            viewBox="0 0 64 40"
            width="64"
            height="40"
            aria-hidden="true"
            focusable="false"
        >
            {frame}
            {children}
        </svg>
    );
}

const bar = (x: number, y: number, width: number, height = 3) => (
    <rect
        key={`${x}-${y}`}
        x={x}
        y={y}
        width={width}
        height={height}
        rx="1.5"
        fill="currentColor"
    />
);

const picture = (x: number, y: number, width: number, height: number) => (
    <rect
        key={`pic-${x}-${y}`}
        x={x}
        y={y}
        width={width}
        height={height}
        rx="2"
        fill="currentColor"
        fillOpacity="0.28"
    />
);

export const layoutIcons = {
    /** Hero: picture to the side of the text. */
    split: (
        <Wireframe>
            {bar(8, 11, 20, 4)}
            {bar(8, 19, 22, 2.5)}
            {bar(8, 24, 18, 2.5)}
            {bar(8, 30, 10, 4)}
            {picture(36, 7, 21, 26)}
        </Wireframe>
    ),
    /** Hero and Text: everything centered. */
    centered: (
        <Wireframe>
            {bar(20, 9, 24, 4)}
            {bar(15, 18, 34, 2.5)}
            {bar(19, 23, 26, 2.5)}
            {bar(26, 30, 12, 4)}
        </Wireframe>
    ),
    /** Hero: picture fills the background, text on top. */
    image: (
        <Wireframe>
            {picture(3, 3, 58, 34)}
            {bar(20, 12, 24, 4)}
            {bar(15, 21, 34, 2.5)}
            {bar(26, 28, 12, 4)}
        </Wireframe>
    ),
    /** Text: one left-aligned column. */
    default: (
        <Wireframe>
            {bar(8, 9, 24, 4)}
            {bar(8, 18, 46, 2.5)}
            {bar(8, 23, 42, 2.5)}
            {bar(8, 28, 34, 2.5)}
        </Wireframe>
    ),
    /** Text: two columns. */
    columns: (
        <Wireframe>
            {bar(8, 9, 24, 4)}
            {bar(8, 18, 21, 2.5)}
            {bar(8, 23, 19, 2.5)}
            {bar(8, 28, 21, 2.5)}
            {bar(35, 18, 21, 2.5)}
            {bar(35, 23, 19, 2.5)}
            {bar(35, 28, 21, 2.5)}
        </Wireframe>
    ),
    /** Services: a row of cards. */
    cards: (
        <Wireframe>
            {picture(6, 8, 15, 24)}
            {picture(24.5, 8, 15, 24)}
            {picture(43, 8, 15, 24)}
            {bar(8, 26, 11, 2)}
            {bar(26.5, 26, 11, 2)}
            {bar(45, 26, 11, 2)}
        </Wireframe>
    ),
    /** Services: icons with a line of text each. */
    icons: (
        <Wireframe>
            <circle
                cx="12"
                cy="11"
                r="3.5"
                fill="currentColor"
                fillOpacity="0.28"
            />
            {bar(20, 9.5, 30, 3)}
            <circle
                cx="12"
                cy="20"
                r="3.5"
                fill="currentColor"
                fillOpacity="0.28"
            />
            {bar(20, 18.5, 26, 3)}
            <circle
                cx="12"
                cy="29"
                r="3.5"
                fill="currentColor"
                fillOpacity="0.28"
            />
            {bar(20, 27.5, 32, 3)}
        </Wireframe>
    ),
    /** Services: pictures alternate from side to side. */
    rows: (
        <Wireframe>
            {picture(6, 6, 18, 12)}
            {bar(29, 9, 26, 3)}
            {bar(29, 14, 20, 2.5)}
            {bar(9, 25, 26, 3)}
            {bar(9, 30, 20, 2.5)}
            {picture(40, 22, 18, 12)}
        </Wireframe>
    ),
} as const;

export type LayoutIcon = keyof typeof layoutIcons;

/**
 * A vertical set of layout wireframes. The names stay available to screen
 * readers and as hover text.
 */
export function layoutField<T extends string>(
    label: string,
    options: readonly { value: T; label: string; icon: LayoutIcon }[],
): CustomField<T | undefined> {
    return {
        type: 'custom',
        label,
        render: ({ id, value, onChange, readOnly }) => (
            <div
                id={id}
                className="editor-layout-options"
                role="radiogroup"
                aria-label={label}
            >
                {options.map((option) => (
                    <button
                        key={option.value}
                        type="button"
                        role="radio"
                        aria-checked={value === option.value}
                        aria-label={option.label}
                        title={option.label}
                        disabled={readOnly}
                        onClick={() => onChange(option.value)}
                    >
                        {layoutIcons[option.icon]}
                    </button>
                ))}
            </div>
        ),
    };
}
