import {
    createUsePuck,
    InlineTextField,
    registerOverlayPortal,
} from '@puckeditor/core';
import { createContext, useContext } from 'react';
import type { ComponentPropsWithoutRef } from 'react';
import { OpenBlockInspector } from './block-placeholder';

export type CanvasImageTarget = {
    blockId: string;
    path: string;
    value: string | null;
    trigger: HTMLButtonElement;
};

export const CanvasEditing = createContext<{
    openImage: (target: CanvasImageTarget) => void;
} | null>(null);

const useCanvasPuck = createUsePuck();

export function showCanvasCopy(
    value: string | null | undefined,
    editing: boolean,
) {
    // Keep a field mounted when the owner erases its last character.
    return Boolean(value) || (editing && value === '');
}

type CanvasTextProps = {
    blockId: string;
    path: string;
    value: string | null | undefined;
    label: string;
    multiline?: boolean;
};

export function CanvasText(props: CanvasTextProps & { editing: boolean }) {
    const inWorkspace = useContext(CanvasEditing);

    return props.editing && inWorkspace ? (
        <EditableText {...props} />
    ) : (
        props.value
    );
}

function EditableText({
    blockId,
    path,
    value,
    label,
    multiline = false,
}: CanvasTextProps) {
    const canEdit = useCanvasPuck(({ getItemById, getPermissions }) => {
        const item = getItemById(blockId);
        return Boolean(item && getPermissions({ item }).edit);
    });
    if (!canEdit) {
        return value;
    }

    return (
        <span
            ref={(wrapper) => {
                const field =
                    wrapper?.querySelector<HTMLElement>('[contenteditable]');
                if (field) {
                    field.tabIndex = 0;
                    field.setAttribute('role', 'textbox');
                    field.setAttribute('aria-label', label);
                    field.setAttribute('aria-multiline', String(multiline));
                }
            }}
            onClickCapture={(event) =>
                event.currentTarget
                    .querySelector<HTMLElement>('[contenteditable]')
                    ?.focus({ preventScroll: true })
            }
        >
            <InlineTextField
                componentId={blockId}
                propPath={path}
                value={value}
                placeholder={label}
                isReadOnly={false}
                opts={{ disableLineBreaks: !multiline }}
            />
        </span>
    );
}

export function CanvasButton({
    onClick,
    ...props
}: ComponentPropsWithoutRef<'button'>) {
    return (
        <button
            {...props}
            type="button"
            ref={(element) =>
                registerOverlayPortal(element, { disableDrag: true })
            }
            onClick={(event) => {
                event.stopPropagation();
                onClick?.(event);
            }}
        />
    );
}

export function CanvasAction({
    blockId,
    itemIndex,
    editLabel,
    children,
    className,
    ...props
}: Omit<ComponentPropsWithoutRef<'button'>, 'onClick'> & {
    blockId?: string;
    itemIndex?: number;
    editLabel: string;
}) {
    const openInspector = useContext(OpenBlockInspector);
    if (!blockId || !openInspector) {
        return <span className={className}>{children}</span>;
    }

    return (
        <CanvasButton
            {...props}
            className={className}
            aria-label={editLabel}
            title={editLabel}
            onClick={() => openInspector(blockId, itemIndex)}
        >
            {children}
        </CanvasButton>
    );
}
