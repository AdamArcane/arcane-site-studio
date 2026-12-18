import { useId, useState } from 'react';
import { appearanceGroups } from './appearance';
import type { Appearance } from './appearance';
import { FontPicker } from './font-picker';
import { StyleColorField } from './style-color-field';
import { textColor } from './theme';
import type { FontKey, SiteTheme } from './theme';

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

    return (
        <div className="editor-inspector-field">
            <label htmlFor={id}>
                {label} ({unit})
            </label>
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
                    setDraft(event.currentTarget.value);
                    setInvalid(false);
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
                    setDraft(null);
                    setInvalid(false);
                }}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        event.currentTarget.blur();
                    } else if (event.key === 'Escape' && draft !== null) {
                        event.stopPropagation();
                        setDraft(null);
                        setInvalid(false);
                    }
                }}
            />
            {invalid && (
                <p
                    className="editor-style-color-error"
                    id={`${id}-error`}
                    role="alert"
                >
                    Enter a whole number from {min} to {max}.
                </p>
            )}
        </div>
    );
}

export function AppearancePanel({
    type,
    value,
    theme,
    accentSection,
    sectionBackground,
    readOnly,
    onChange,
    onReset,
}: {
    type: string;
    value?: Appearance | null;
    theme: SiteTheme;
    accentSection: boolean;
    sectionBackground?: string;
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
            {appearanceGroups(type).map(({ label: group, fields }) => (
                <details className="editor-appearance-group" key={group}>
                    <summary>{group}</summary>
                    <div className="editor-appearance-fields" key={resetCount}>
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
                                        onChange={(next) =>
                                            update(key, next ?? undefined)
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
                                        onChange={(next) => update(key, next)}
                                    />
                                );
                            }

                            const id = `${fieldPrefix}-${key}`;
                            if (field.format === 'font') {
                                return (
                                    <div
                                        className="editor-inspector-field"
                                        key={key}
                                    >
                                        <label htmlFor={id}>
                                            {field.label}
                                        </label>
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
                                    </div>
                                );
                            }

                            return (
                                <div
                                    className="editor-inspector-field"
                                    key={key}
                                >
                                    <label htmlFor={id}>{field.label}</label>
                                    <select
                                        id={id}
                                        value={setting ?? ''}
                                        disabled={readOnly}
                                        onChange={(event) =>
                                            update(
                                                key,
                                                event.currentTarget.value ||
                                                    undefined,
                                            )
                                        }
                                    >
                                        <option value="">Default</option>
                                        {Object.entries<string>(
                                            field.options,
                                        ).map(([option, label]) => (
                                            <option key={option} value={option}>
                                                {label}
                                            </option>
                                        ))}
                                    </select>
                                </div>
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
