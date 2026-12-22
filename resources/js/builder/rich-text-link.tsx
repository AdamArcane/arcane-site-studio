import { RichTextMenu } from '@puckeditor/core';
import type { RichtextField } from '@puckeditor/core';
import { Link2 } from 'lucide-react';
import { useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { isLinkTarget, normalizeLinkInput } from './rich-text-links';

type MenuProps = Parameters<NonNullable<RichtextField['renderMenu']>>[0];

/** Puck re-renders the menu only when this changes, so the Link button follows the selection. */
export const richTextLinkSelector = ({
    editor,
}: {
    editor: MenuProps['editor'];
}) => ({
    linked: editor?.isActive('link') ?? false,
    hasSelection: editor ? !editor.state.selection.empty : false,
});

const linkError =
    'Use an HTTPS link, a page path such as /about, or a section such as #section-faq.';

/** The Body field's toolbar: Puck has no link control, so this adds one with a form below it. */
export function RichTextBodyMenu({ editor, editorState, readOnly }: MenuProps) {
    const [open, setOpen] = useState(false);
    const [value, setValue] = useState('');
    const [error, setError] = useState<string | null>(null);
    const selection = editorState as Partial<
        ReturnType<typeof richTextLinkSelector>
    > | null;
    const linked = selection?.linked ?? false;
    const canLink = !readOnly && (linked || selection?.hasSelection === true);

    const close = () => {
        setOpen(false);
        setError(null);
    };
    const show = () => {
        setValue(
            (editor?.getAttributes('link').href as string | undefined) ?? '',
        );
        setError(null);
        setOpen(true);
    };
    const remove = () => {
        editor?.chain().focus().extendMarkRange('link').unsetLink().run();
        close();
    };
    const apply = () => {
        const href = normalizeLinkInput(value);
        if (!href) {
            return remove();
        }
        if (!isLinkTarget(href)) {
            return setError(linkError);
        }
        editor?.chain().focus().extendMarkRange('link').setLink({ href }).run();
        close();
    };

    return (
        <div className="grid gap-2">
            <RichTextMenu>
                <RichTextMenu.Group>
                    <RichTextMenu.Bold />
                    <RichTextMenu.Italic />
                    <RichTextMenu.Underline />
                    <RichTextMenu.Strikethrough />
                </RichTextMenu.Group>
                <RichTextMenu.Group>
                    <RichTextMenu.BulletList />
                    <RichTextMenu.OrderedList />
                </RichTextMenu.Group>
                <RichTextMenu.Group>
                    <RichTextMenu.Control
                        icon={<Link2 size={16} />}
                        title={
                            canLink
                                ? linked
                                    ? 'Edit link'
                                    : 'Add link'
                                : 'Select text to add a link'
                        }
                        active={linked}
                        disabled={!canLink}
                        onClick={() => (open ? close() : show())}
                    />
                </RichTextMenu.Group>
            </RichTextMenu>
            {open && (
                // Not a <form>: the inspector may sit inside one, and Enter would submit that.
                <div
                    role="group"
                    aria-label="Link"
                    className="grid gap-2 rounded-md border p-2"
                    onKeyDown={(event: KeyboardEvent) => {
                        if (event.key === 'Enter' || event.key === 'Escape') {
                            // Puck listens for these keys to change the selected block.
                            event.preventDefault();
                            event.stopPropagation();
                            if (event.key === 'Enter') {
                                apply();
                            } else {
                                close();
                            }
                        }
                    }}
                >
                    <label
                        className="text-xs font-medium"
                        htmlFor="rich-text-link-url"
                    >
                        Link to
                    </label>
                    <Input
                        id="rich-text-link-url"
                        value={value}
                        autoFocus
                        placeholder="https://example.com or /about"
                        aria-invalid={error ? true : undefined}
                        aria-describedby={
                            error ? 'rich-text-link-error' : undefined
                        }
                        onChange={(event) => {
                            setValue(event.target.value);
                            setError(null);
                        }}
                    />
                    {error && (
                        <p
                            id="rich-text-link-error"
                            role="alert"
                            className="text-xs text-destructive"
                        >
                            {error}
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" size="sm" onClick={apply}>
                            {linked ? 'Update link' : 'Add link'}
                        </Button>
                        {linked && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={remove}
                            >
                                Remove link
                            </Button>
                        )}
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={close}
                        >
                            Cancel
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}
