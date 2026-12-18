import { createUsePuck } from '@puckeditor/core';
import type { CustomField } from '@puckeditor/core';
import { useId, useState } from 'react';
import type { RenderDesign } from './theme';

const useLinkPuck = createUsePuck();

type Suggestion = { value: string; title: string; hint: string };
type Block = { props?: Record<string, unknown> };

/** Anchors set in Block Style on this page, including inside columns. */
function pageAnchors(content: readonly Block[]): string[] {
    return content.flatMap((block) => {
        const props = block.props ?? {};
        const anchor = (props.presentation as { anchor?: unknown } | undefined)
            ?.anchor;
        const nested = [props.left, props.right].flatMap((items) =>
            Array.isArray(items) ? pageAnchors(items as Block[]) : [],
        );

        return [
            ...(typeof anchor === 'string' && anchor
                ? [`#section-${anchor}`]
                : []),
            ...nested,
        ];
    });
}

function suggestionsFor(
    value: string,
    pages: readonly { title: string; path: string }[],
    anchors: readonly string[],
): Suggestion[] {
    const query = value.trim().toLowerCase();
    if (!query || /^https?:/.test(query)) {
        return [];
    }

    if (query.startsWith('#')) {
        return anchors
            .filter((anchor) => anchor.includes(query) && anchor !== query)
            .map((anchor) => ({
                value: anchor,
                title: anchor,
                hint: 'Section on this page',
            }));
    }

    const typed = query.replace(/^\//, '');

    return pages
        .filter(
            ({ title, path }) =>
                path !== '/' + typed &&
                (title.toLowerCase().includes(typed) ||
                    path.toLowerCase().includes(typed)),
        )
        .map(({ title, path }) => ({ value: path, title, hint: path }));
}

function LinkInput({
    id,
    value,
    empty,
    readOnly,
    pages,
    onChange,
}: {
    id?: string;
    value: string | null | undefined;
    empty: '' | null;
    readOnly?: boolean;
    pages: readonly { title: string; path: string }[];
    onChange: (value: string | null) => void;
}) {
    const content = useLinkPuck((state) => state.appState.data.content);
    const listId = useId();
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const text = value ?? '';
    const suggestions = open
        ? suggestionsFor(text, pages, pageAnchors(content as Block[]))
        : [];
    const showing = suggestions.length > 0;

    function choose(suggestion: Suggestion) {
        onChange(suggestion.value);
        setOpen(false);
    }

    return (
        <div className="editor-link-field">
            <input
                id={id}
                type="text"
                role="combobox"
                aria-expanded={showing}
                aria-controls={showing ? listId : undefined}
                aria-activedescendant={
                    showing ? `${listId}-${active}` : undefined
                }
                aria-autocomplete="list"
                autoComplete="off"
                spellCheck={false}
                className="editor-link-input"
                value={text}
                disabled={readOnly}
                onChange={(event) => {
                    onChange(
                        event.target.value === '' ? empty : event.target.value,
                    );
                    setActive(0);
                    setOpen(true);
                }}
                onBlur={() => setOpen(false)}
                onKeyDown={(event) => {
                    if (!showing) {
                        return;
                    }
                    if (event.key === 'ArrowDown') {
                        event.preventDefault();
                        setActive((active + 1) % suggestions.length);
                    } else if (event.key === 'ArrowUp') {
                        event.preventDefault();
                        setActive(
                            (active + suggestions.length - 1) %
                                suggestions.length,
                        );
                    } else if (event.key === 'Enter') {
                        event.preventDefault();
                        choose(suggestions[active] ?? suggestions[0]);
                    } else if (event.key === 'Escape') {
                        event.stopPropagation();
                        setOpen(false);
                    }
                }}
            />
            {showing && (
                <ul
                    id={listId}
                    role="listbox"
                    className="editor-link-suggestions"
                >
                    {suggestions.map((suggestion, index) => (
                        <li
                            key={suggestion.value}
                            id={`${listId}-${index}`}
                            role="option"
                            aria-selected={index === active}
                            // Before the input's blur closes the list.
                            onMouseDown={(event) => {
                                event.preventDefault();
                                choose(suggestion);
                            }}
                            onMouseEnter={() => setActive(index)}
                        >
                            <span>{suggestion.title}</span>
                            <small>{suggestion.hint}</small>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/**
 * A text field for a link that offers this website's pages (and the page's own
 * anchors after typing `#`) while the owner types. Choosing one inserts its
 * path, such as `/about`.
 */
export function linkField<Empty extends '' | null = null>(
    label: string,
    design: RenderDesign | undefined,
    empty: Empty = null as Empty,
): CustomField<Empty extends '' ? string : string | null> {
    type Value = Empty extends '' ? string : string | null;

    return {
        type: 'custom',
        label,
        render: ({ id, value, onChange, readOnly }) => (
            <LinkInput
                id={id}
                value={value}
                empty={empty}
                readOnly={readOnly}
                pages={design?.pages ?? []}
                onChange={(next) => onChange(next as Value)}
            />
        ),
    };
}
