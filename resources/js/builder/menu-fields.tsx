import { Link } from '@inertiajs/react';
import { edit } from '@/routes/site-chrome';

/** Which of the automatic menus a typed list, or a hidden menu, has replaced. */
export type Menus = {
    header: 'pages' | 'custom' | 'hidden';
    footer: 'pages' | 'custom';
};

/** Checkboxes are preceded by a "0" so that unchecking one is submitted. */
export function MenuFields({
    siteId,
    menus,
    header,
    footer,
}: {
    siteId: number;
    menus: Menus;
    header: boolean;
    footer: boolean;
}) {
    const overridden = menus.header !== 'pages' || menus.footer !== 'pages';

    return (
        <fieldset className="grid gap-2 text-sm">
            <legend className="mb-1 font-medium">Menus</legend>
            {(
                [
                    ['show_in_header', 'Show in header menu', header],
                    ['show_in_footer', 'Show in footer', footer],
                ] as const
            ).map(([name, label, checked]) => (
                <label key={name} className="flex items-center gap-2">
                    <input type="hidden" name={name} value="0" />
                    <input
                        type="checkbox"
                        name={name}
                        value="1"
                        defaultChecked={checked}
                    />
                    {label}
                </label>
            ))}
            {overridden && (
                <p className="text-muted-foreground">
                    {menus.header === 'custom' &&
                        'Your header uses its own list of links, so the header choice has no effect. '}
                    {menus.header === 'hidden' &&
                        'The header menu is turned off or the header is hidden. '}
                    {menus.footer === 'custom' &&
                        'Your footer uses its own list of links, so the footer choice has no effect. '}
                    <Link href={edit(siteId)} className="underline">
                        Header and footer settings
                    </Link>
                </p>
            )}
        </fieldset>
    );
}
