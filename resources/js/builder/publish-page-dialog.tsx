import { useState } from 'react';
import { ReadinessList } from '@/builder/readiness';
import type { Issue } from '@/builder/readiness';
import type { SavedPage } from '@/builder/types';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type PagePublication = {
    domain: string | null;
    subdomain: string | null;
    requiresSetup: boolean;
    version: number;
    publishedVersion: number | null;
    url: string | null;
    publishUrl: string;
    pageId: number;
    homepageId: number | null;
    makeHomepage?: boolean;
    pages: SavedPage[];
};

export type PublishSetup = {
    subdomain: string;
    homepage: number;
    homepage_version: number;
};

type Props = {
    publication: Pick<
        PagePublication,
        | 'domain'
        | 'subdomain'
        | 'requiresSetup'
        | 'pageId'
        | 'pages'
        | 'homepageId'
    >;
    pageTitle?: string;
    makeHomepage?: boolean;
    open: boolean;
    busy: boolean;
    error?: string;
    issues?: Issue[];
    editUrl?: string;
    onFix?: (blockId: string) => void;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: () => void;
    onSubmit: (setup?: PublishSetup) => void;
};

export function PublishPageDialog({
    publication,
    pageTitle,
    makeHomepage = false,
    open,
    busy,
    error,
    issues = [],
    editUrl,
    onFix,
    onOpenChange,
    onCloseAutoFocus,
    onSubmit,
}: Props) {
    const [subdomain, setSubdomain] = useState(publication.subdomain ?? '');
    const [homepage, setHomepage] = useState(
        publication.homepageId ?? publication.pageId,
    );
    const home = publication.pages.find((page) => page.id === homepage);
    const { requiresSetup } = publication;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className="max-h-[calc(100dvh-2rem)] overflow-y-auto"
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    onCloseAutoFocus();
                }}
            >
                <DialogHeader>
                    <DialogTitle>
                        {requiresSetup
                            ? 'Set up publishing'
                            : makeHomepage
                              ? 'Publish homepage'
                              : 'Publish page'}
                    </DialogTitle>
                    <DialogDescription>
                        {requiresSetup
                            ? 'Choose the public address and homepage for your website.'
                            : makeHomepage
                              ? `Publish “${pageTitle}” as the homepage visitors see at your site’s main address.`
                              : `Publish the saved draft of “${pageTitle}” to your live website.`}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (busy) {
                            return;
                        }
                        if (!requiresSetup) {
                            onSubmit();
                        } else if (home) {
                            onSubmit({
                                subdomain,
                                homepage: home.id,
                                homepage_version: home.draft_version,
                            });
                        }
                    }}
                >
                    {requiresSetup && (
                        <>
                            <div className="space-y-2">
                                <Label htmlFor="publish-subdomain">
                                    Subdomain
                                </Label>
                                <Input
                                    id="publish-subdomain"
                                    value={subdomain}
                                    onChange={(event) =>
                                        setSubdomain(
                                            event.target.value.toLowerCase(),
                                        )
                                    }
                                    maxLength={63}
                                    pattern="[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?"
                                    readOnly={
                                        publication.subdomain !== null || busy
                                    }
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    required
                                />
                                <p className="text-sm wrap-anywhere text-muted-foreground">
                                    {subdomain || 'your-subdomain'}.
                                    {publication.domain}
                                </p>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="publish-homepage">
                                    Homepage
                                </Label>
                                <select
                                    id="publish-homepage"
                                    className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring"
                                    value={homepage}
                                    onChange={(event) =>
                                        setHomepage(Number(event.target.value))
                                    }
                                    disabled={busy}
                                >
                                    {publication.pages.map((page) => (
                                        <option key={page.id} value={page.id}>
                                            {page.title}
                                        </option>
                                    ))}
                                </select>
                                {homepage !== publication.pageId && (
                                    <p className="text-sm text-muted-foreground">
                                        This also publishes the saved draft of
                                        the selected homepage.
                                    </p>
                                )}
                            </div>
                        </>
                    )}
                    {issues.length > 0 && (
                        <ReadinessList
                            issues={issues}
                            editUrl={editUrl}
                            onFix={onFix}
                        />
                    )}
                    {error && (
                        <p role="alert" className="text-sm text-destructive">
                            {error}
                        </p>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={busy}>
                            {busy
                                ? 'Publishing…'
                                : issues.length > 0
                                  ? 'Publish anyway'
                                  : makeHomepage && !requiresSetup
                                    ? 'Publish homepage'
                                    : 'Publish page'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
