import { ChevronLeft, ChevronRight, icons, Link2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useState } from 'react';

const names = Object.keys(icons) as (keyof typeof icons)[];
const entries = names.map((name) => ({
    name,
    label: name
        .replace(/([A-Z])([A-Z][a-z])/g, '$1 $2')
        .replace(/([a-z0-9])([A-Z])/g, '$1 $2'),
}));
const pageSize = 30;

export function CatalogIcon({ name, size }: { name: string; size: number }) {
    const Icon = Object.hasOwn(icons, name)
        ? icons[name as keyof typeof icons]
        : Link2;

    return <Icon size={size} aria-hidden="true" />;
}

export default function IconCatalog({
    selected,
    onSelect,
}: {
    selected?: string;
    onSelect: (name: string) => void;
}) {
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(0);
    const search = query.toLowerCase().replace(/[^a-z0-9]/g, '');
    const matches = entries.filter(({ name }) =>
        name.toLowerCase().includes(search),
    );
    const pageCount = Math.ceil(matches.length / pageSize);

    return (
        <div className="grid gap-2">
            <Input
                type="search"
                aria-label="Search Lucide icons"
                placeholder="Search Lucide icons"
                value={query}
                onChange={(event) => {
                    setQuery(event.currentTarget.value);
                    setPage(0);
                }}
            />
            {pageCount ? (
                <>
                    <div
                        className="grid grid-cols-[repeat(auto-fit,minmax(2.5rem,1fr))] gap-1"
                        role="group"
                        aria-label="Lucide icons"
                    >
                        {matches
                            .slice(page * pageSize, (page + 1) * pageSize)
                            .map(({ name, label }) => {
                                const Icon = icons[name];

                                return (
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        type="button"
                                        key={name}
                                        title={label}
                                        aria-label={label}
                                        aria-pressed={name === selected}
                                        className="aria-pressed:bg-primary aria-pressed:text-primary-foreground"
                                        onClick={() => onSelect(name)}
                                    >
                                        <Icon size={18} aria-hidden="true" />
                                    </Button>
                                );
                            })}
                    </div>
                    {pageCount > 1 && (
                        <div className="flex items-center justify-between text-sm text-muted-foreground">
                            <Button
                                variant="outline"
                                size="icon"
                                type="button"
                                aria-label="Previous icon page"
                                disabled={page === 0}
                                onClick={() => setPage(page - 1)}
                            >
                                <ChevronLeft size={18} aria-hidden="true" />
                            </Button>
                            <span>
                                {page + 1} / {pageCount}
                            </span>
                            <Button
                                variant="outline"
                                size="icon"
                                type="button"
                                aria-label="Next icon page"
                                disabled={page + 1 === pageCount}
                                onClick={() => setPage(page + 1)}
                            >
                                <ChevronRight size={18} aria-hidden="true" />
                            </Button>
                        </div>
                    )}
                </>
            ) : (
                <p role="status">No matching icons.</p>
            )}
        </div>
    );
}
