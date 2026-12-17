import { useState } from 'react';

const KEY = 'editor-tools-width';
const MIN = 256;
const MAX = 512;
const DEFAULT = 320;

const clamp = (width: number) =>
    Math.min(MAX, Math.max(MIN, Math.round(width)));

/** The width of the left sidebar, remembered between pages and visits. */
export function useToolPanelWidth() {
    const [width, setWidth] = useState(() =>
        clamp(Number(window.localStorage.getItem(KEY)) || DEFAULT),
    );

    function resize(next: number) {
        setWidth(clamp(next));
        window.localStorage.setItem(KEY, String(clamp(next)));
    }

    return [width, resize] as const;
}

export function ToolPanelResizer({
    width,
    onResize,
}: {
    width: number;
    onResize: (width: number) => void;
}) {
    return (
        <div
            role="separator"
            aria-label="Resize tool panel"
            aria-orientation="vertical"
            aria-valuemin={MIN}
            aria-valuemax={MAX}
            aria-valuenow={width}
            tabIndex={0}
            className="editor-tools-resizer"
            title="Drag to resize. Double-click to reset."
            onDoubleClick={() => onResize(DEFAULT)}
            // Capture keeps the drag alive while the pointer is over the canvas iframe.
            onPointerDown={(event) => {
                event.preventDefault();
                event.currentTarget.setPointerCapture(event.pointerId);
            }}
            onPointerMove={(event) => {
                const handle = event.currentTarget;

                if (handle.hasPointerCapture(event.pointerId)) {
                    const sidebar = handle.parentElement;
                    onResize(
                        event.clientX -
                            (sidebar?.getBoundingClientRect().left ?? 0),
                    );
                }
            }}
            onKeyDown={(event) => {
                const next = {
                    ArrowLeft: width - 16,
                    ArrowRight: width + 16,
                    Home: MIN,
                    End: MAX,
                }[event.key];

                if (next !== undefined) {
                    event.preventDefault();
                    onResize(next);
                }
            }}
        />
    );
}
