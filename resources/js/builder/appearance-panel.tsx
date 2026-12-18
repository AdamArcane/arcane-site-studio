import {
    AlignCenter,
    AlignLeft,
    AlignRight,
    ArrowDown,
    ArrowLeft,
    ArrowRight,
    ArrowUp,
    ChevronRight,
    PanelLeft,
    PanelRight,
    RotateCcw,
    Rows3,
    WrapText,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useId, useState } from 'react';
import { appearanceGroups } from './appearance';
import type { Appearance } from './appearance';
import { AssetPicker } from '@/components/asset-picker';
import { FontPicker } from './font-picker';
import { StyleColorField } from './style-color-field';
import { textColor } from './theme';
import type { FontKey, SiteTheme } from './theme';

function ResetButton({
    label,
    onClick,
}: {
    label: string;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            className="editor-style-reset"
            title={`Reset ${label.toLowerCase()}`}
            onClick={onClick}
        >
            <RotateCcw aria-hidden="true" />
            <span className="sr-only">Reset {label.toLowerCase()}</span>
        </button>
    );
}

export function StyleRow({
    label,
    htmlFor,
    isSet,
    readOnly,
    onReset,
    children,
    error,
}: {
    label: string;
    htmlFor?: string;
    isSet: boolean;
    readOnly: boolean;
    onReset: () => void;
    children: React.ReactNode;
    error?: React.ReactNode;
}) {
    return (
        <div className="editor-style-row" data-set={isSet || undefined}>
            <label htmlFor={htmlFor}>{label}</label>
            <div className="editor-style-control">
                {children}
                {isSet && !readOnly && (
                    <ResetButton label={label} onClick={onReset} />
                )}
            </div>
            {error}
        </div>
    );
}

function StyleSliderField({
    label,
    unit,
    min,
    max,
    initial,
    value,
    readOnly,
    onChange,
}: {
    label: string;
    unit: string;
    min: number;
    max: number;
    /** Shown until the owner moves the slider. */
    initial: number;
    value?: number;
    readOnly: boolean;
    onChange: (next: number | undefined) => void;
}) {
    const id = useId();

    return (
        <StyleRow
            label={label}
            htmlFor={id}
            isSet={value !== undefined}
            readOnly={readOnly}
            onReset={() => onChange(undefined)}
        >
            <span className="editor-style-slider">
                <input
                    id={id}
                    type="range"
                    min={min}
                    max={max}
                    step={1}
                    value={value ?? initial}
                    disabled={readOnly}
                    aria-valuetext={`${value ?? initial}${unit}`}
                    onChange={(event) =>
                        onChange(event.currentTarget.valueAsNumber)
                    }
                />
                <output htmlFor={id}>
                    {value ?? initial}
                    {unit}
                </output>
            </span>
        </StyleRow>
    );
}

function StyleNumberField({
    label,
    unit,
    min,
    max,
    value,
    readOnly,
    onChange,
}: {
    label: string;
    unit: string;
    min: number;
    max: number;
    value?: number;
    readOnly: boolean;
    onChange: (next: number | undefined) => void;
}) {
    const [draft, setDraft] = useState<string | null>(null);
    const [invalid, setInvalid] = useState(false);
    const id = useId();

    function clearDraft() {
        setDraft(null);
        setInvalid(false);
    }

    return (
        <StyleRow
            label={label}
            htmlFor={id}
            isSet={value !== undefined}
            readOnly={readOnly}
            onReset={() => {
                clearDraft();
                onChange(undefined);
            }}
            error={
                invalid && (
                    <p
                        className="editor-style-color-error"
                        id={`${id}-error`}
                        role="alert"
                    >
                        Enter a whole number from {min} to {max}.
                    </p>
                )
            }
        >
            <span className="editor-style-number">
                <input
                    id={id}
                    type="number"
                    min={min}
                    max={max}
                    step={1}
                    value={draft ?? value ?? ''}
                    placeholder="Default"
                    disabled={readOnly}
                    aria-invalid={invalid}
                    aria-describedby={invalid ? `${id}-error` : undefined}
                    onChange={(event) => {
                        const input = event.currentTarget;
                        setDraft(input.value);
                        setInvalid(false);
                        // Arrow keys and the spinner always land on a valid
                        // number, so the page updates as you step. Half-typed
                        // values wait until the field is left.
                        if (
                            input.value !== '' &&
                            input.validity.valid &&
                            input.valueAsNumber !== value
                        ) {
                            onChange(input.valueAsNumber);
                        }
                    }}
                    onBlur={(event) => {
                        const input = event.currentTarget;
                        if (!input.validity.valid) {
                            setInvalid(true);
                            return;
                        }
                        if (draft !== null) {
                            const next =
                                draft === '' ? undefined : input.valueAsNumber;
                            if (next !== value) {
                                onChange(next);
                            }
                        }
                        clearDraft();
                    }}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            event.currentTarget.blur();
                        } else if (event.key === 'Escape' && draft !== null) {
                            event.stopPropagation();
                            clearDraft();
                        }
                    }}
                />
                <span aria-hidden="true">{unit}</span>
            </span>
        </StyleRow>
    );
}

// Short option sets read faster as icons, the way page builders show them.
const choiceIcons: Record<string, Record<string, LucideIcon>> = {
    buttonAlignment: {
        start: AlignLeft,
        center: AlignCenter,
        end: AlignRight,
    },
    captionAlignment: {
        left: AlignLeft,
        center: AlignCenter,
        right: AlignRight,
    },
    imageSide: { left: PanelLeft, right: PanelRight },
    buttonGroupLayout: { row: WrapText, column: Rows3 },
    iconDirection: {
        row: ArrowRight,
        'row-reverse': ArrowLeft,
        column: ArrowDown,
        'column-reverse': ArrowUp,
    },
};

function StyleChoiceField({
    fieldKey,
    label,
    options,
    value,
    readOnly,
    onChange,
}: {
    fieldKey: string;
    label: string;
    options: Record<string, string>;
    value?: string;
    readOnly: boolean;
    onChange: (next: string | undefined) => void;
}) {
    const id = useId();
    const icons = choiceIcons[fieldKey];
    const entries = Object.entries(options);
    const segmented =
        entries.length <= 4 &&
        (icons !== undefined || entries.every(([, text]) => text.length <= 6));

    if (!segmented) {
        return (
            <StyleRow
                label={label}
                htmlFor={id}
                isSet={value !== undefined}
                readOnly={readOnly}
                onReset={() => onChange(undefined)}
            >
                <select
                    id={id}
                    value={value ?? ''}
                    disabled={readOnly}
                    onChange={(event) =>
                        onChange(event.currentTarget.value || undefined)
                    }
                >
                    <option value="">Default</option>
                    {entries.map(([option, text]) => (
                        <option key={option} value={option}>
                            {text}
                        </option>
                    ))}
                </select>
            </StyleRow>
        );
    }

    return (
        <StyleRow
            label={label}
            isSet={value !== undefined}
            readOnly={readOnly}
            onReset={() => onChange(undefined)}
        >
            <div
                className="editor-style-segments"
                role="group"
                aria-label={label}
            >
                {entries.map(([option, text]) => {
                    const Icon = icons?.[option];
                    return (
                        <button
                            key={option}
                            type="button"
                            title={text}
                            aria-pressed={value === option}
                            aria-label={icons ? text : undefined}
                            disabled={readOnly}
                            onClick={() =>
                                onChange(value === option ? undefined : option)
                            }
                        >
                            {Icon ? <Icon aria-hidden="true" /> : text}
                        </button>
                    );
                })}
            </div>
        </StyleRow>
    );
}

export function AppearancePanel({
    type,
    value,
    theme,
    accentSection,
    sectionBackground,
    hiddenGroups = [],
    readOnly,
    onChange,
    onReset,
}: {
    type: string;
    value?: Appearance | null;
    theme: SiteTheme;
    accentSection: boolean;
    sectionBackground?: string;
    /** Groups kept out of the panel until something asks for them. */
    hiddenGroups?: readonly string[];
    readOnly: boolean;
    onChange: (next: Appearance | null) => void;
    onReset?: () => void;
}) {
    const [resetCount, setResetCount] = useState(0);
    const fieldPrefix = useId();
    function styleColor(key: string) {
        const setting = value?.[key];
        return typeof setting === 'string' ? setting : undefined;
    }

    const accentInk = textColor(theme.accent);
    const sectionInk = textColor(
        sectionBackground ?? (accentSection ? theme.accent : theme.surface),
    );
    const customButtonBackground = styleColor('buttonBackground');
    const buttonBackground =
        customButtonBackground ?? (accentSection ? accentInk : theme.accent);
    const buttonInk =
        styleColor('buttonColor') ??
        (customButtonBackground
            ? textColor(customButtonBackground)
            : accentSection
              ? theme.accent
              : accentInk);
    const hoverBackground =
        styleColor('buttonHoverBackground') ?? buttonBackground;
    const hoverInk =
        styleColor('buttonHoverColor') ??
        (value?.buttonHoverBackground && !value?.buttonColor
            ? textColor(hoverBackground)
            : buttonInk);
    const swatches: Record<string, string> = {
        backgroundColor: theme.surface,
        overlayColor: '#000000',
        cardBackground: theme.surface,
        fieldBackground: theme.surface,
        headingColor: sectionInk,
        bodyColor: sectionInk,
        buttonBackground,
        buttonColor: buttonInk,
        buttonHoverBackground: hoverBackground,
        buttonHoverColor: hoverInk,
        buttonBorderColor: buttonInk,
        buttonHoverBorderColor: styleColor('buttonBorderColor') ?? hoverInk,
        iconColor: buttonInk,
        iconHoverColor: styleColor('iconColor') ?? hoverInk,
    };

    function update(key: string, next: string | number | undefined) {
        const style = { ...value };
        if (next === undefined) {
            delete style[key];
        } else {
            style[key] = next;
        }
        onChange(Object.keys(style).length > 0 ? style : null);
    }

    return (
        <>
            {appearanceGroups(type)
                .filter(({ label }) => !hiddenGroups.includes(label))
                .map(({ label: group, fields }, index) => (
                    <details
                        className="editor-appearance-group"
                        key={group}
                        open={index === 0 || undefined}
                    >
                        <summary>
                            <ChevronRight aria-hidden="true" />
                            {group}
                        </summary>
                        <div
                            className="editor-appearance-fields"
                            key={resetCount}
                        >
                            {fields.map((field) => {
                                const key = field.key;
                                const setting = value?.[key];
                                if (field.kind === 'color') {
                                    return (
                                        <StyleColorField
                                            key={key}
                                            label={field.label}
                                            defaultSwatch={
                                                swatches[key] ?? sectionInk
                                            }
                                            value={
                                                typeof setting === 'string'
                                                    ? setting
                                                    : undefined
                                            }
                                            readOnly={readOnly}
                                            inline
                                            onChange={(next) =>
                                                update(key, next ?? undefined)
                                            }
                                        />
                                    );
                                }

                                if (field.kind === 'image') {
                                    const id = `${fieldPrefix}-${key}`;
                                    return (
                                        <StyleRow
                                            key={key}
                                            label={field.label}
                                            htmlFor={id}
                                            isSet={typeof setting === 'string'}
                                            readOnly={readOnly}
                                            onReset={() =>
                                                update(key, undefined)
                                            }
                                        >
                                            <AssetPicker
                                                id={id}
                                                label={field.label}
                                                value={
                                                    typeof setting === 'string'
                                                        ? setting
                                                        : null
                                                }
                                                disabled={readOnly}
                                                onChange={(next) =>
                                                    update(
                                                        key,
                                                        next ?? undefined,
                                                    )
                                                }
                                            />
                                        </StyleRow>
                                    );
                                }

                                if (
                                    field.kind === 'number' &&
                                    field.control === 'slider'
                                ) {
                                    return (
                                        <StyleSliderField
                                            key={key}
                                            label={field.label}
                                            unit={field.unit}
                                            min={field.min}
                                            max={field.max}
                                            initial={50}
                                            value={
                                                typeof setting === 'number'
                                                    ? setting
                                                    : undefined
                                            }
                                            readOnly={readOnly}
                                            onChange={(next) =>
                                                update(key, next)
                                            }
                                        />
                                    );
                                }

                                if (field.kind === 'number') {
                                    return (
                                        <StyleNumberField
                                            key={key}
                                            label={field.label}
                                            unit={field.unit}
                                            min={field.min}
                                            max={field.max}
                                            value={
                                                typeof setting === 'number'
                                                    ? setting
                                                    : undefined
                                            }
                                            readOnly={readOnly}
                                            onChange={(next) =>
                                                update(key, next)
                                            }
                                        />
                                    );
                                }

                                const id = `${fieldPrefix}-${key}`;
                                if (field.format === 'font') {
                                    return (
                                        <StyleRow
                                            key={key}
                                            label={field.label}
                                            htmlFor={id}
                                            isSet={typeof setting === 'string'}
                                            readOnly={readOnly}
                                            onReset={() =>
                                                update(key, undefined)
                                            }
                                        >
                                            <FontPicker
                                                id={id}
                                                headings={key === 'headingFont'}
                                                allowDefault
                                                className="w-full"
                                                disabled={readOnly}
                                                value={
                                                    typeof setting === 'string'
                                                        ? (setting as FontKey)
                                                        : undefined
                                                }
                                                onChange={(next) =>
                                                    update(key, next)
                                                }
                                            />
                                        </StyleRow>
                                    );
                                }

                                return (
                                    <StyleChoiceField
                                        key={key}
                                        fieldKey={key}
                                        label={field.label}
                                        options={field.options}
                                        value={
                                            typeof setting === 'string'
                                                ? setting
                                                : undefined
                                        }
                                        readOnly={readOnly}
                                        onChange={(next) => update(key, next)}
                                    />
                                );
                            })}
                        </div>
                    </details>
                ))}
            {onReset && (
                <button
                    type="button"
                    className="editor-reset-style"
                    disabled={readOnly}
                    onClick={() => {
                        setResetCount((count) => count + 1);
                        onReset();
                    }}
                >
                    {type === 'Container'
                        ? 'Reset block style'
                        : 'Reset content style'}
                </button>
            )}
        </>
    );
}
