import { useId, useState } from 'react';

export function hexColor(value?: string | null) {
    return value && /^#[0-9a-fA-F]{6}$/.test(value) ? value : undefined;
}

export function StyleColorField({
    label,
    defaultSwatch,
    value,
    onChange,
    readOnly,
}: {
    label: string;
    defaultSwatch: string;
    value?: string | null;
    onChange: (value: string | null) => void;
    readOnly: boolean;
}) {
    const id = useId();
    const color = hexColor(value);
    const [draft, setDraft] = useState<string | null>(null);
    const [invalid, setInvalid] = useState(false);

    function clearDraft() {
        setDraft(null);
        setInvalid(false);
    }

    function applyDraft() {
        if (draft === null) {
            return;
        }

        const digits = draft.trim().replace(/^#/, '');
        const nextColor = hexColor(`#${digits}`);

        if (!nextColor) {
            setInvalid(true);
            return;
        }

        clearDraft();
        if (nextColor !== color) {
            onChange(nextColor);
        }
    }

    return (
        <div className="editor-style-color-field">
            <label htmlFor={id}>{label}</label>
            <div className="editor-style-color">
                <input
                    type="color"
                    aria-label={`${label} swatch`}
                    value={color ?? defaultSwatch}
                    disabled={readOnly}
                    onChange={(event) => {
                        clearDraft();
                        onChange(event.currentTarget.value);
                    }}
                />
                <input
                    id={id}
                    type="text"
                    aria-invalid={invalid}
                    aria-describedby={invalid ? `${id}-error` : undefined}
                    placeholder="Automatic"
                    value={draft ?? color ?? ''}
                    autoComplete="off"
                    autoCapitalize="off"
                    spellCheck={false}
                    disabled={readOnly}
                    onChange={(event) => {
                        setDraft(event.currentTarget.value);
                        setInvalid(false);
                    }}
                    onBlur={applyDraft}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            applyDraft();
                        } else if (event.key === 'Escape' && draft !== null) {
                            event.stopPropagation();
                            clearDraft();
                        }
                    }}
                />
                <button
                    type="button"
                    disabled={readOnly}
                    onClick={() => {
                        clearDraft();
                        onChange(value ? null : defaultSwatch);
                    }}
                >
                    {value ? 'Reset' : 'Use swatch'}
                    <span className="sr-only"> {label.toLowerCase()}</span>
                </button>
            </div>
            {invalid && (
                <p
                    id={`${id}-error`}
                    className="editor-style-color-error"
                    role="alert"
                >
                    Enter a six-digit hex color like #336699.
                </p>
            )}
        </div>
    );
}
