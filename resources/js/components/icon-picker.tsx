import { Shapes } from 'lucide-react';
import { lazy, Suspense, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';

const IconCatalog = lazy(() => import('./icon-catalog'));
const CatalogIcon = lazy(() =>
    import('./icon-catalog').then(({ CatalogIcon }) => ({
        default: CatalogIcon,
    })),
);

export type LucideIconSelection = `lucide:${string}`;

export function lucideIconName(value?: string) {
    return value?.startsWith('lucide:')
        ? value.slice('lucide:'.length)
        : undefined;
}

export function ChosenIcon({
    value,
    size,
    fallback,
}: {
    value?: string;
    size: number;
    fallback: ReactNode;
}) {
    const name = lucideIconName(value);
    return name ? (
        <Suspense fallback={fallback}>
            <CatalogIcon name={name} size={size} />
        </Suspense>
    ) : (
        fallback
    );
}

export function IconPicker({
    value,
    onChange,
    disabled,
}: {
    value?: string;
    onChange: (icon: LucideIconSelection) => void;
    disabled?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const id = useId();
    const trigger = useRef<HTMLButtonElement>(null);
    const name = lucideIconName(value);

    return (
        <div className="grid min-w-0 gap-2">
            <Button
                ref={trigger}
                type="button"
                variant="outline"
                size="sm"
                className="w-fit max-w-full"
                aria-controls={id}
                aria-expanded={open && !disabled}
                disabled={disabled}
                onClick={() => setOpen(!open)}
            >
                <Shapes aria-hidden="true" />
                Browse Lucide icons
            </Button>
            <div id={id}>
                {open && !disabled && (
                    <Suspense fallback={<p role="status">Loading icons…</p>}>
                        <IconCatalog
                            selected={name}
                            onSelect={(next) => {
                                onChange(`lucide:${next}`);
                                setOpen(false);
                                trigger.current?.focus();
                            }}
                        />
                    </Suspense>
                )}
            </div>
        </div>
    );
}
