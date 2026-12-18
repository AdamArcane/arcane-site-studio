import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { update } from '@/routes/pages';
import { MenuFields } from './menu-fields';
import type { Menus } from './menu-fields';
import type { PagePublication } from './publish-page-dialog';

export type PageSettingsValues = {
    siteId: number;
    siteName: string;
    menus: Menus;
    page: {
        id: number;
        title: string;
        slug: string;
        seo_title: string | null;
        seo_description: string | null;
        show_in_header: boolean;
        show_in_footer: boolean;
    };
};

type Props = PageSettingsValues & {
    hidden: boolean;
    onSaved: (publication: Partial<PagePublication>) => void;
};

/** Stays mounted while hidden, so switching tools keeps unsaved typing. */
export function PageSettings({
    siteId,
    siteName,
    menus,
    page,
    hidden,
    onSaved,
}: Props) {
    return (
        <Form
            {...update.form({ site: siteId, page: page.id })}
            // Leave the canvas and its unsaved edits alone.
            options={{
                preserveState: true,
                preserveScroll: true,
                only: ['page', 'pages', 'publication', 'menus', 'design'],
            }}
            onSuccess={(response) =>
                onSaved(response.props.publication as Partial<PagePublication>)
            }
            setDefaultsOnSuccess
            className="editor-page-settings"
            hidden={hidden}
        >
            {({ errors, processing, isDirty }) => (
                <>
                    <div>
                        <Label htmlFor="page-settings-title">Title</Label>
                        <Input
                            id="page-settings-title"
                            name="title"
                            defaultValue={page.title}
                            required
                            maxLength={120}
                        />
                        <InputError message={errors.title} />
                    </div>
                    <div>
                        <Label htmlFor="page-settings-slug">
                            Page URL path
                        </Label>
                        <Input
                            id="page-settings-slug"
                            name="slug"
                            defaultValue={page.slug}
                            pattern="[a-z0-9]+(-[a-z0-9]+)*"
                            title="Lowercase letters, numbers, and single hyphens"
                            required
                            maxLength={120}
                        />
                        <InputError message={errors.slug} />
                    </div>
                    <div>
                        <Label htmlFor="page-settings-seo-title">
                            Search title
                        </Label>
                        <Input
                            id="page-settings-seo-title"
                            name="seo_title"
                            defaultValue={page.seo_title ?? ''}
                            placeholder={`${page.title} · ${siteName}`}
                            maxLength={120}
                        />
                        <InputError message={errors.seo_title} />
                    </div>
                    <div>
                        <Label htmlFor="page-settings-seo-description">
                            Search description
                        </Label>
                        <textarea
                            id="page-settings-seo-description"
                            name="seo_description"
                            defaultValue={page.seo_description ?? ''}
                            maxLength={320}
                            rows={4}
                        />
                        <InputError message={errors.seo_description} />
                    </div>
                    <MenuFields
                        siteId={siteId}
                        menus={menus}
                        header={page.show_in_header}
                        footer={page.show_in_footer}
                    />
                    <p className="editor-page-settings-note">
                        Changes reach your live website when you publish this
                        page.
                    </p>
                    <Button size="sm" disabled={processing || !isDirty}>
                        {processing ? 'Saving…' : 'Save page settings'}
                    </Button>
                </>
            )}
        </Form>
    );
}
