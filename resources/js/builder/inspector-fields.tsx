import { createUsePuck, FieldGroup, FieldTab } from '@puckeditor/core';
import type { CustomField, SelectField } from '@puckeditor/core';
import { AlignCenter, AlignLeft, AlignRight, RotateCcw } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { createContext, useContext, useId } from 'react';
import type { ReactNode } from 'react';
import type { Appearance } from './appearance';
import { AppearancePanel, StyleRow } from './appearance-panel';
import {
    screenOptions,
    screensFor,
    styleOptions,
    toggleScreen,
} from './block-presentation';
import type { BlockPresentation } from './block-presentation';
import { builderConfig } from './components';
import {
    defaultSocialAppearance,
    socialAppearanceFields,
} from './social-links';
import type { RenderDesign, SiteTheme } from './theme';

const PresentationSettings = createContext(false);
const customBackgroundKeys = [
    'backgroundColor',
    'backgroundImage',
    'overlayColor',
    'overlayOpacity',
] as const;
const useInspectorPuck = createUsePuck();

const columnWidthField: SelectField = {
    type: 'select',
    label: 'Column widths',
    options: [
        { value: 'equal', label: 'Equal' },
        { value: 'left', label: 'Wider left' },
        { value: 'right', label: 'Wider right' },
    ],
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
    onReset,
    disabled,
}: {
    label: string;
    options: readonly { key: T; label: string; icon: LucideIcon }[];
    selected: readonly T[];
    onToggle: (key: T) => void;
    onReset?: () => void;
    disabled: boolean;
}) {
    return (
        <StyleRow
            label={label}
            isSet={Boolean(onReset)}
            readOnly={disabled}
            onReset={() => onReset?.()}
        >
            <div
                className="editor-style-segments"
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
                        disabled={disabled}
                        onClick={() => onToggle(key)}
                    >
                        <Icon aria-hidden="true" />
                    </button>
                ))}
            </div>
        </StyleRow>
    );
}

function InspectorSelect<T extends string>({
    label,
    options,
    value,
    defaultValue = 'default' as T,
    update,
    disabled,
}: {
    label: string;
    options: Record<T, string>;
    value: T;
    defaultValue?: T;
    update: (value: T) => void;
    disabled: boolean;
}) {
    const id = useId();

    return (
        <StyleRow
            label={label}
            htmlFor={id}
            isSet={value !== defaultValue}
            readOnly={disabled}
            onReset={() => update(defaultValue)}
        >
            <select
                id={id}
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
        </StyleRow>
    );
}

type AppearanceField = CustomField<Appearance | null | undefined>;
type PresentationField = CustomField<BlockPresentation | null | undefined>;

function ContentAppearance({
    type,
    theme,
    value,
    readOnly = false,
    onChange,
}: Parameters<AppearanceField['render']>[0] & {
    type: string;
    theme: SiteTheme;
}) {
    const selectedItem = useInspectorPuck((state) => state.selectedItem);
    const dispatch = useInspectorPuck((state) => state.dispatch);
    const getSelectorForId = useInspectorPuck(
        (state) => state.getSelectorForId,
    );
    const presentation: BlockPresentation =
        selectedItem?.props.presentation ?? {};
    const backgroundColor = presentation.container?.backgroundColor;
    const sectionBackground =
        typeof backgroundColor === 'string' ? backgroundColor : undefined;

    function reset() {
        if (type !== 'SocialLinks' && type !== 'Columns') {
            onChange(null);
            return;
        }

        // A single history entry restores the style and the separate widget props.
        if (!selectedItem || readOnly) {
            return;
        }

        const selector = getSelectorForId(selectedItem.props.id);
        if (!selector) {
            return;
        }

        const defaults =
            type === 'SocialLinks'
                ? defaultSocialAppearance
                : { width: 'equal' };
        dispatch({
            type: 'replace',
            destinationIndex: selector.index,
            destinationZone: selector.zone,
            data: {
                ...selectedItem,
                props: {
                    ...selectedItem.props,
                    ...defaults,
                    contentStyle: null,
                },
            },
        });
    }

    return (
        <div className="editor-inspector-controls">
            <AppearancePanel
                type={type}
                value={value}
                theme={theme}
                accentSection={
                    !sectionBackground &&
                    (presentation.tone === 'accent' ||
                        (type === 'Hero' &&
                            (!presentation.tone ||
                                presentation.tone === 'default')))
                }
                sectionBackground={sectionBackground}
                readOnly={readOnly}
                onChange={onChange}
                onReset={reset}
            />
        </div>
    );
}

function PresentationControls({
    theme,
    customCss,
    value: saved,
    onChange,
    readOnly = false,
}: Parameters<PresentationField['render']>[0] & {
    theme: SiteTheme;
    customCss: boolean;
}) {
    const settings = useContext(PresentationSettings);
    const helpId = useId();
    const value = saved ?? {};
    // Backgrounds saved before "Custom" existed show up as Custom too.
    const customBackground =
        value.tone === 'custom' ||
        customBackgroundKeys.some(
            (key) => value.container?.[key] !== undefined,
        );

    function update(patch: Partial<BlockPresentation>) {
        onChange({ ...value, ...patch });
    }

    if (settings) {
        const visibility = value.visibility ?? 'all';
        const visibleScreens = screensFor(visibility);
        const anchor = value.anchor ?? '';
        const invalidAnchor =
            anchor !== '' && !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(anchor);

        return (
            <div className="editor-inspector-controls">
                <IconOptions
                    label="Visibility"
                    options={screenOptions}
                    selected={visibleScreens}
                    disabled={readOnly}
                    onToggle={(screen) =>
                        update({ visibility: toggleScreen(visibility, screen) })
                    }
                />
                {!visibleScreens.length && (
                    <p className="editor-anchor-help">Draft editor only</p>
                )}
                <div className="editor-style-row">
                    <label htmlFor={`${helpId}-anchor`}>Anchor name</label>
                    <div className="editor-style-control">
                        <input
                            id={`${helpId}-anchor`}
                            value={anchor}
                            maxLength={60}
                            placeholder="faq"
                            disabled={readOnly}
                            aria-describedby={helpId}
                            aria-invalid={invalidAnchor}
                            onChange={(event) =>
                                update({ anchor: event.target.value || null })
                            }
                        />
                    </div>
                </div>
                <p className="editor-anchor-help" id={helpId}>
                    Use lowercase letters, numbers, and hyphens. Link to the
                    block with{' '}
                    <code>
                        #section-{!invalidAnchor && anchor ? anchor : 'faq'}
                    </code>
                    .
                </p>
                {customCss && (
                    <>
                        <div className="editor-style-row">
                            <label htmlFor={`${helpId}-class-names`}>
                                CSS class names
                            </label>
                            <span className="editor-style-control editor-class-input">
                                <span aria-hidden="true">custom-</span>
                                <input
                                    id={`${helpId}-class-names`}
                                    value={value.classes ?? ''}
                                    maxLength={200}
                                    placeholder="highlight"
                                    disabled={readOnly}
                                    aria-describedby={`${helpId}-classes`}
                                    onChange={(event) =>
                                        update({
                                            classes:
                                                event.target.value.replace(
                                                    /[^A-Za-z0-9 -]/g,
                                                    '',
                                                ) || null,
                                        })
                                    }
                                />
                            </span>
                        </div>
                        <p
                            className="editor-anchor-help"
                            id={`${helpId}-classes`}
                        >
                            For your custom CSS. Separate names with spaces.
                            Each one gets the <code>custom-</code> prefix.
                        </p>
                    </>
                )}
            </div>
        );
    }

    return (
        <div className="editor-inspector-controls">
            <InspectorSelect
                label="Background"
                options={styleOptions.tone}
                value={value.tone ?? 'default'}
                disabled={readOnly}
                update={(tone) => {
                    const container = { ...value.container };
                    delete container.backgroundColor;
                    update({
                        tone,
                        container: Object.keys(container).length
                            ? container
                            : null,
                    });
                }}
            />
            {value.container?.backgroundColor && (
                <p className="editor-anchor-help">
                    The custom background is active.
                </p>
            )}
            <IconOptions
                label="Alignment"
                options={alignmentOptions}
                selected={[value.alignment ?? 'default']}
                disabled={readOnly}
                onToggle={(alignment) => update({ alignment })}
                onReset={
                    value.alignment && value.alignment !== 'default'
                        ? () => update({ alignment: 'default' })
                        : undefined
                }
            />
            <InspectorSelect
                label="Vertical spacing"
                options={styleOptions.spacing}
                value={value.spacing ?? 'default'}
                disabled={readOnly}
                update={(spacing) => update({ spacing })}
            />
            <InspectorSelect
                label="Content width"
                options={styleOptions.width}
                value={value.width ?? 'default'}
                disabled={readOnly}
                update={(width) => update({ width })}
            />
            <AppearancePanel
                type="Container"
                value={value.container}
                theme={theme}
                accentSection={false}
                hiddenGroups={customBackground ? [] : ['Custom background']}
                readOnly={readOnly}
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
    );
}

function withInspectorFields<T extends { fields?: object }>(
    type: string,
    component: T,
    theme: SiteTheme,
    customCss: boolean,
): T {
    const appearanceKey = type === 'CallToAction' ? 'ctaStyle' : 'contentStyle';
    const appearance: AppearanceField = {
        type: 'custom',
        render: (props) => (
            <ContentAppearance {...props} type={type} theme={theme} />
        ),
    };
    const presentation: PresentationField = {
        type: 'custom',
        render: (props) => (
            <PresentationControls
                {...props}
                theme={theme}
                customCss={customCss}
            />
        ),
    };
    const social = type === 'SocialLinks' ? socialAppearanceFields : {};
    const widths = type === 'Columns' ? { width: columnWidthField } : {};
    const additionalFields = {
        [appearanceKey]: appearance,
        presentation,
        ...social,
        ...widths,
    };

    return {
        ...component,
        fields: { ...component.fields, ...additionalFields },
        renderFields: ({ fields }: { fields: Record<string, ReactNode> }) => (
            <>
                <FieldTab label="Content">
                    {Object.entries(fields)
                        .filter(
                            ([key]) => !Object.hasOwn(additionalFields, key),
                        )
                        .map(([, field]) => field)}
                </FieldTab>
                <FieldTab label="Style">
                    {type === 'SocialLinks' && (
                        <FieldGroup
                            label="Social link appearance"
                            variant="flush"
                            collapsible={false}
                        >
                            {Object.keys(social).map((key) => fields[key])}
                        </FieldGroup>
                    )}
                    {type === 'Columns' && fields.width}
                    {fields[appearanceKey]}
                </FieldTab>
                <FieldTab label="Block Style">{fields.presentation}</FieldTab>
                <FieldTab label="Settings">
                    <PresentationSettings.Provider value>
                        {fields.presentation}
                    </PresentationSettings.Provider>
                </FieldTab>
            </>
        ),
    };
}

export function editorConfig(design: RenderDesign) {
    const config = builderConfig(design);
    type BlockType = keyof typeof config.components;

    function registerFields<K extends BlockType>(type: K) {
        config.components[type] = withInspectorFields(
            type,
            config.components[type],
            design.theme,
            design.customCss ?? false,
        );
    }

    (Object.keys(config.components) as BlockType[]).forEach(registerFields);
    return config;
}
