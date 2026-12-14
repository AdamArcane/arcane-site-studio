import { Form } from '@inertiajs/react';
import { Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type Column<T> = {
    header: string;
    cell: (row: T) => ReactNode;
    numeric?: boolean;
};

/** A table from the medium breakpoint up, and labelled cards on phones. */
export function AdminList<T>({
    label,
    columns,
    rows,
    rowKey,
    empty,
}: {
    label: string;
    columns: Column<T>[];
    rows: T[];
    rowKey: (row: T) => string | number;
    empty: string;
}) {
    if (!rows.length) {
        return (
            <p className="rounded-xl border border-dashed bg-card p-8 text-center text-sm text-muted-foreground">
                {empty}
            </p>
        );
    }

    const [first, ...rest] = columns;

    return (
        <>
            <div className="hidden overflow-x-auto rounded-xl border bg-card md:block">
                <table className="w-full text-left text-sm">
                    <caption className="sr-only">{label}</caption>
                    <thead className="border-b text-muted-foreground">
                        <tr>
                            {columns.map((column) => (
                                <th
                                    key={column.header}
                                    scope="col"
                                    className={`px-4 py-3 font-medium ${column.numeric ? 'text-right' : ''}`}
                                >
                                    {column.header}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {rows.map((row) => (
                            <tr key={rowKey(row)}>
                                {columns.map((column) => (
                                    <td
                                        key={column.header}
                                        className={`px-4 py-3 align-top wrap-anywhere ${column.numeric ? 'text-right tabular-nums' : ''}`}
                                    >
                                        {column.cell(row)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <ul aria-label={label} className="space-y-3 md:hidden">
                {rows.map((row) => (
                    <li
                        key={rowKey(row)}
                        className="rounded-xl border bg-card p-4 text-sm wrap-anywhere"
                    >
                        <div className="font-medium">{first.cell(row)}</div>
                        <dl className="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 border-t pt-3">
                            {rest.map((column) => (
                                <div key={column.header} className="contents">
                                    <dt className="text-muted-foreground">
                                        {column.header}
                                    </dt>
                                    <dd className="text-right">
                                        {column.cell(row)}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </li>
                ))}
            </ul>
        </>
    );
}

export function AdminSearch({
    action,
    label,
    value,
    account,
}: {
    action: string;
    label: string;
    value: string;
    account?: number;
}) {
    return (
        <Form action={action} method="get" className="flex max-w-md gap-2">
            {({ processing }) => (
                <>
                    {account !== undefined && (
                        <input type="hidden" name="account" value={account} />
                    )}
                    <Input
                        key={value}
                        type="search"
                        name="search"
                        defaultValue={value}
                        maxLength={100}
                        aria-label={label}
                        placeholder={label}
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={processing}
                    >
                        <Search aria-hidden="true" />
                        Search
                    </Button>
                </>
            )}
        </Form>
    );
}

export const formatNumber = (value: number) => value.toLocaleString();

export const formatDate = (value: string | null) =>
    value ? new Date(value).toLocaleDateString() : 'Never';
