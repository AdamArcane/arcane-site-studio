import { Form } from '@inertiajs/react';
import { LoaderCircle, Plus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/pages';

function suggestedPath(title: string) {
    return title
        .normalize('NFKD')
        .toLowerCase()
        .replace(/\p{Mark}/gu, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-/, '')
        .slice(0, 120)
        .replace(/-$/, '');
}

export function AddPageDialog({ siteId }: { siteId: number }) {
    const [title, setTitle] = useState('');
    const [customPath, setCustomPath] = useState<string | null>(null);
    const path =
        customPath ?? (suggestedPath(title) || (title.trim() ? 'page' : ''));

    return (
        <Dialog
            onOpenChange={(open) => {
                if (open) {
                    setTitle('');
                    setCustomPath(null);
                }
            }}
        >
            <DialogTrigger asChild>
                <Button>
                    <Plus aria-hidden="true" /> Add page
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add page</DialogTitle>
                    <DialogDescription>
                        Start with a blank draft and open it in the page editor.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...store.form(siteId)}
                    errorBag="createPage"
                    className="space-y-4"
                >
                    {({ errors, processing, clearErrors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="new-title">Page title</Label>
                                <Input
                                    id="new-title"
                                    name="title"
                                    placeholder="About us"
                                    value={title}
                                    onChange={(event) => {
                                        setTitle(event.target.value);
                                        clearErrors('title');
                                        if (customPath === null) {
                                            clearErrors('slug');
                                        }
                                    }}
                                    maxLength={120}
                                    required
                                    aria-invalid={Boolean(errors.title)}
                                    aria-describedby={
                                        errors.title
                                            ? 'new-title-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="new-title-error"
                                    message={errors.title}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="new-path">Page URL path</Label>
                                <div className="flex items-center gap-2">
                                    <span
                                        aria-hidden="true"
                                        className="text-muted-foreground"
                                    >
                                        /
                                    </span>
                                    <Input
                                        id="new-path"
                                        name="slug"
                                        value={path}
                                        onChange={(event) => {
                                            setCustomPath(event.target.value);
                                            clearErrors('slug');
                                        }}
                                        pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                        title="Use lowercase letters, numbers, and hyphens."
                                        maxLength={120}
                                        required
                                        aria-invalid={Boolean(errors.slug)}
                                        aria-describedby="new-path-help"
                                    />
                                </div>
                                <div id="new-path-help" aria-live="polite">
                                    {errors.slug ? (
                                        <InputError message={errors.slug} />
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            Suggested from the title. You can
                                            change it.
                                        </p>
                                    )}
                                </div>
                            </div>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {processing && (
                                        <LoaderCircle
                                            aria-hidden="true"
                                            className="motion-safe:animate-spin"
                                        />
                                    )}
                                    {processing
                                        ? 'Creating page…'
                                        : 'Create page'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
