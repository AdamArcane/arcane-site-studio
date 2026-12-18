import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { fontGroups, fonts } from './theme';
import type { FontKey } from './theme';

// Radix reserves the empty string, so "no choice" needs a value of its own.
const none = 'default';

/** A font dropdown that shows each name in its own face. */
export function FontPicker({
    id,
    value,
    headings,
    allowDefault = false,
    disabled,
    className,
    onChange,
}: {
    id: string;
    value?: FontKey;
    /** Whether display and script faces are offered. */
    headings: boolean;
    allowDefault?: boolean;
    disabled?: boolean;
    className?: string;
    onChange: (next: FontKey | undefined) => void;
}) {
    return (
        <Select
            value={value ?? none}
            disabled={disabled}
            onValueChange={(next) =>
                onChange(next === none ? undefined : (next as FontKey))
            }
        >
            <SelectTrigger id={id} className={className}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent
                align="start"
                avoidCollisions
                collisionPadding={8}
                className="max-h-[min(22rem,var(--radix-select-content-available-height))]"
            >
                {allowDefault && <SelectItem value={none}>Default</SelectItem>}
                {fontGroups
                    .filter(([group]) => headings || group !== 'display')
                    .map(([group, label]) => (
                        <SelectGroup key={group}>
                            <SelectLabel>{label}</SelectLabel>
                            {Object.entries(fonts)
                                .filter(([, font]) => font.group === group)
                                .map(([key, font]) => (
                                    <SelectItem key={key} value={key}>
                                        <span
                                            className="text-base"
                                            style={{ fontFamily: font.family }}
                                        >
                                            {font.label}
                                        </span>
                                    </SelectItem>
                                ))}
                        </SelectGroup>
                    ))}
            </SelectContent>
        </Select>
    );
}
