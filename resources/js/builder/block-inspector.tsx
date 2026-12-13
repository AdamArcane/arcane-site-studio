import { Puck, usePuck } from '@puckeditor/core';
import { AlignCenter, AlignLeft, AlignRight, RotateCcw } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import {
    screenOptions,
    screensFor,
    styleOptions,
    toggleScreen,
} from './block-presentation';
import type { BlockPresentation } from './block-presentation';
import type { Appearance } from './appearance';
import { AppearancePanel } from './appearance-panel';
import type { ColumnWidth } from './extra-blocks';
import { defaultSocialAppearance, SocialLinkStyle } from './social-links';
import type { SocialAppearance } from './social-links';
import type { SiteTheme } from './theme';

const tabs = ['Content', 'Style', 'Block Style', 'Settings'] as const;
export type InspectorTab = (typeof tabs)[number];

const columnWidths = {
    equal: 'Equal',
    left: 'Wider left',
    right: 'Wider right',
} as const;

const styleLabels = {
    tone: 'Background',
    spacing: 'Vertical spacing',
    width: 'Content width',
};

const alignmentOptions = [
    { key: 'default', label: 'Block default', icon: RotateCcw },
    { key: 'left', label: 'Align left', icon: AlignLeft },
    { key: 'center', label: 'Align center', icon: AlignCenter },
    { key: 'right', label: 'Align right', icon: AlignRight },
] as const;

function IconOptions<T extends string>({
    label,
    options,
    selected,
    onToggle,
}: {
    label: string;
    options: readonly { key: T; label: string; icon: LucideIcon }[];
    selected: readonly T[];
    onToggle: (key: T) => void;
}) {
    return (
        <div className="editor-inspector-field">
            <span>{label}</span>
            <div
                className="editor-inspector-icon-bar"
                role="group"
                aria-label={label}
            >
                {options.map(({ key, label, icon: Icon }) => (
                    <button
                        key={key}
                        type="button"
                        title={label}
                        aria-label={label}
                        aria-pressed={selected.includes(key)}
                        onClick={() => onToggle(key)}
                    >
                        <Icon size={18} aria-hidden="true" />
                    </button>
                ))}
            </div>
        </div>
    );
}

function InspectorSelect<T extends string>({
    label,
    options,
    value,
    update,
    disabled,
}: {
    label: string;
    options: Partial<Record<T, string>>;
    value: T;
    update: (value: T) => void;
    disabled?: boolean;
}) {
    return (
        <label className="editor-inspector-field">
            <span>{label}</span>
            <select
                value={value}
                disabled={disabled}
                onChange={(event) => update(event.target.value as T)}
            >
                {Object.entries(options).map(([key, title]) => (
                    <option key={key} value={key}>
                        {String(title)}
                    </option>
                ))}
            </select>
        </label>
    );
}

export function BlockInspector({
    theme,
    tab,
    onTabChange,
}: {
    theme: SiteTheme;
    tab: InspectorTab;
    onTabChange: (tab: InspectorTab) => void;
}) {
    const { selectedItem, getSelectorForId, getPermissions, dispatch } =
        usePuck();
    const canEdit = selectedItem && getPermissions({ item: selectedItem }).edit;
    const isSocialLinks = selectedItem?.type === 'SocialLinks';
    const isColumns = selectedItem?.type === 'Columns';
    const presentation: BlockPresentation =
        selectedItem?.props.presentation ?? {};
    const backgroundColor = presentation.container?.backgroundColor;
    const sectionBackground =
        typeof backgroundColor === 'string' ? backgroundColor : undefined;
    const visibility = presentation.visibility ?? 'all';
    const visibleScreens = screensFor(visibility);
    const anchor = presentation.anchor ?? '';
    const invalidAnchor =
        anchor !== '' && !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(anchor);

    function updateProps(
        patch: Partial<SocialAppearance> & {
            presentation?: BlockPresentation;
            width?: ColumnWidth;
            ctaStyle?: Appearance | null;
            contentStyle?: Appearance | null;
        },
    ) {
        if (!selectedItem || !canEdit) {
            return;
        }

        const selector = getSelectorForId(selectedItem.props.id);
        if (!selector) {
            return;
        }

        dispatch({
            type: 'replace',
            destinationIndex: selector.index,
            destinationZone: selector.zone,
            data: {
                ...selectedItem,
                props: {
                    ...selectedItem.props,
                    ...patch,
                },
            },
        });
    }

    function update(patch: Partial<BlockPresentation>) {
        updateProps({ presentation: { ...presentation, ...patch } });
    }

    return (
        <>
            <div
                className="editor-inspector-tabs"
                role="group"
                aria-label="Inspector panels"
            >
                {tabs.map((name) => (
                    <button
                        key={name}
                        type="button"
                        aria-pressed={tab === name}
                        disabled={!selectedItem}
                        onClick={() => onTabChange(name)}
                    >
                        {name}
                    </button>
                ))}
            </div>
            {!selectedItem ? (
                <p className="editor-placeholder">
                    Select a block on the canvas or in Layers to edit it.
                </p>
            ) : tab === 'Content' ? (
                <Puck.Fields />
            ) : tab === 'Style' ? (
                <div key="style" className="editor-inspector-controls">
                    {isSocialLinks && (
                        <SocialLinkStyle
                            key={`social-${selectedItem.props.id}`}
                            value={selectedItem.props}
                            onChange={updateProps}
                            readOnly={!canEdit}
                        />
                    )}
                    {isColumns && (
                        <InspectorSelect<ColumnWidth>
                            label="Column widths"
                            options={columnWidths}
                            value={selectedItem.props.width ?? 'equal'}
                            disabled={!canEdit}
                            update={(width) => updateProps({ width })}
                        />
                    )}
                    <AppearancePanel
                        key={`appearance-${selectedItem.props.id}`}
                        type={selectedItem.type}
                        value={
                            selectedItem.type === 'CallToAction'
                                ? selectedItem.props.ctaStyle
                                : selectedItem.props.contentStyle
                        }
                        theme={theme}
                        accentSection={
                            !sectionBackground &&
                            (presentation.tone === 'accent' ||
                                (selectedItem.type === 'Hero' &&
                                    (!presentation.tone ||
                                        presentation.tone === 'default')))
                        }
                        sectionBackground={sectionBackground}
                        readOnly={!canEdit}
                        onChange={(value) =>
                            updateProps(
                                selectedItem.type === 'CallToAction'
                                    ? { ctaStyle: value }
                                    : { contentStyle: value },
                            )
                        }
                        onReset={() => {
                            if (selectedItem.type === 'CallToAction') {
                                updateProps({ ctaStyle: null });
                            } else {
                                updateProps({
                                    ...(isSocialLinks
                                        ? defaultSocialAppearance
                                        : {}),
                                    ...(isColumns ? { width: 'equal' } : {}),
                                    contentStyle: null,
                                });
                            }
                        }}
                    />
                </div>
            ) : tab === 'Block Style' ? (
                <div key="block-style" className="editor-inspector-controls">
                    <InspectorSelect
                        label={styleLabels.tone}
                        options={styleOptions.tone}
                        value={presentation.tone ?? 'default'}
                        disabled={!canEdit}
                        update={(tone) => {
                            const container = { ...presentation.container };
                            delete container.backgroundColor;
                            update({
                                tone,
                                container: Object.keys(container).length
                                    ? container
                                    : null,
                            });
                        }}
                    />
                    {sectionBackground && (
                        <p className="editor-anchor-help">
                            The custom background is active.
                        </p>
                    )}
                    <IconOptions
                        label="Alignment"
                        options={alignmentOptions}
                        selected={[presentation.alignment ?? 'default']}
                        onToggle={(alignment) => update({ alignment })}
                    />
                    <InspectorSelect
                        label={styleLabels.spacing}
                        options={styleOptions.spacing}
                        value={presentation.spacing ?? 'default'}
                        update={(spacing) => update({ spacing })}
                    />
                    <InspectorSelect
                        label={styleLabels.width}
                        options={styleOptions.width}
                        value={presentation.width ?? 'default'}
                        update={(width) => update({ width })}
                    />
                    <AppearancePanel
                        key={selectedItem.props.id}
                        type="Container"
                        value={presentation.container}
                        theme={theme}
                        accentSection={presentation.tone === 'accent'}
                        readOnly={!canEdit}
                        onChange={(container) => update({ container })}
                        onReset={() =>
                            update({
                                tone: 'default',
                                alignment: 'default',
                                spacing: 'default',
                                width: 'default',
                                container: null,
                            })
                        }
                    />
                </div>
            ) : (
                <div key="settings" className="editor-inspector-controls">
                    <IconOptions
                        label="Visibility"
                        options={screenOptions}
                        selected={visibleScreens}
                        onToggle={(screen) =>
                            update({
                                visibility: toggleScreen(visibility, screen),
                            })
                        }
                    />
                    {!visibleScreens.length && (
                        <p className="editor-anchor-help">Draft editor only</p>
                    )}
                    <label className="editor-inspector-field">
                        <span>Anchor name</span>
                        <input
                            value={anchor}
                            maxLength={60}
                            placeholder="faq"
                            aria-describedby="editor-anchor-help"
                            aria-invalid={invalidAnchor}
                            onChange={(event) =>
                                update({ anchor: event.target.value || null })
                            }
                        />
                    </label>
                    <p className="editor-anchor-help" id="editor-anchor-help">
                        Use lowercase letters, numbers, and hyphens. Link to the
                        block with{' '}
                        <code>
                            #section-{!invalidAnchor && anchor ? anchor : 'faq'}
                        </code>
                        .
                    </p>
                </div>
            )}
        </>
    );
}
