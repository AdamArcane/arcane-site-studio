import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const commonPages = [
    'About',
    'Services',
    'Projects',
    'Portfolio',
    'Gallery',
    'Blog',
    'FAQ',
    'Contact',
];

const maximumExtraPages = 4;

export function PageChoices({
    pages,
    onChange,
    title,
    disabled,
}: {
    pages: string[];
    onChange: (pages: string[]) => void;
    title: string;
    disabled: boolean;
}) {
    const [customPage, setCustomPage] = useState('');
    const [customError, setCustomError] = useState('');
    const atLimit = pages.length === maximumExtraPages;
    const options = [
        ...commonPages,
        ...pages.filter((page) => !commonPages.includes(page)),
    ];

    function addCustomPage() {
        const name = customPage.trim();
        if (!name || /[,\r\n]/.test(name)) {
            setCustomError('Enter a page name without commas.');
            return;
        }

        const normalized = name.toLowerCase();
        if (
            ['Home', ...pages].some((page) => page.toLowerCase() === normalized)
        ) {
            setCustomError('That page is already selected.');
            return;
        }

        const option =
            commonPages.find((page) => page.toLowerCase() === normalized) ??
            name;
        onChange([...pages, option]);
        setCustomPage('');
        setCustomError('');
    }

    return (
        <fieldset disabled={disabled} className="space-y-3">
            <legend className="font-serif text-2xl tracking-tight">
                {title}
            </legend>
            <p className="text-sm text-muted-foreground">
                Choose up to five pages. Home is always included.
            </p>
            <div className="grid gap-2 min-[360px]:grid-cols-2">
                <label className="flex items-center gap-3 rounded-lg border p-3">
                    <input
                        type="checkbox"
                        checked
                        disabled
                        className="accent-primary"
                    />
                    Home
                    <span className="ml-auto text-sm text-muted-foreground">
                        Included
                    </span>
                </label>
                {options.map((page) => {
                    const checked = pages.includes(page);
                    return (
                        <label
                            key={page}
                            className="flex min-w-0 cursor-pointer items-center gap-3 rounded-lg border p-3 wrap-anywhere has-checked:border-primary has-checked:bg-primary/5 has-disabled:cursor-default has-disabled:opacity-60"
                        >
                            <input
                                type="checkbox"
                                checked={checked}
                                disabled={atLimit && !checked}
                                className="shrink-0 accent-primary"
                                onChange={() => {
                                    onChange(
                                        checked
                                            ? pages.filter(
                                                  (item) => item !== page,
                                              )
                                            : [...pages, page],
                                    );
                                    setCustomError('');
                                }}
                            />
                            {page}
                        </label>
                    );
                })}
            </div>
            <div className="grid gap-2">
                <Label htmlFor="custom-page">Add a custom page</Label>
                <div className="flex items-center gap-2">
                    <Input
                        id="custom-page"
                        className="text-base"
                        value={customPage}
                        maxLength={60}
                        disabled={atLimit}
                        placeholder="e.g. Events"
                        aria-invalid={Boolean(customError)}
                        aria-describedby={
                            customError ? 'custom-page-error' : undefined
                        }
                        onChange={(event) => {
                            setCustomPage(event.target.value);
                            setCustomError('');
                        }}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                addCustomPage();
                            }
                        }}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        onClick={addCustomPage}
                        disabled={atLimit}
                    >
                        Add
                    </Button>
                </div>
                <InputError id="custom-page-error" message={customError} />
            </div>
        </fieldset>
    );
}
