import { Head } from '@inertiajs/react';
import { AdminList, formatNumber } from '@/components/admin-list';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';

type Row = {
    month: string;
    operation: string;
    model: string;
    calls: number;
    input_tokens: number;
    cached_input_tokens: number;
    output_tokens: number;
};

type Props = {
    totals: { accounts: number; websites: number; published: number };
    usage: Row[];
};

const operations: Record<string, string> = {
    arcane_site_proposal: 'Website generation (retired)',
    arcane_site_critique: 'Website generation edit (retired)',
    arcane_page_generation: 'Page generation',
    arcane_page_critique: 'Page generation edit',
    arcane_assistant: 'Assistant',
    arcane_page_edit: 'Page edit',
    arcane_field_rewrite: 'Text suggestion',
};

export default function AdminUsage({ totals, usage }: Props) {
    return (
        <WorkspacePage>
            <Head title="AI usage · Admin" />
            <WorkspaceHeader title="AI usage">
                <p>Tokens reported by the AI provider, by month in UTC.</p>
            </WorkspaceHeader>
            <dl className="grid grid-cols-3 gap-3">
                {[
                    ['Accounts', totals.accounts],
                    ['Websites', totals.websites],
                    ['Published', totals.published],
                ].map(([label, value]) => (
                    <div key={label} className="rounded-xl border bg-card p-4">
                        <dt className="text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="font-serif text-3xl tabular-nums">
                            {formatNumber(Number(value))}
                        </dd>
                    </div>
                ))}
            </dl>
            <AdminList<Row>
                label="AI usage by month, operation and model"
                rows={usage}
                rowKey={(row) => `${row.month}:${row.operation}:${row.model}`}
                empty="No AI calls have been recorded yet."
                columns={[
                    {
                        header: 'Operation',
                        cell: (row) =>
                            operations[row.operation] ?? row.operation,
                    },
                    { header: 'Month', cell: (row) => row.month },
                    { header: 'Model', cell: (row) => row.model },
                    {
                        header: 'Calls',
                        numeric: true,
                        cell: (row) => formatNumber(row.calls),
                    },
                    {
                        header: 'Input tokens',
                        numeric: true,
                        cell: (row) => formatNumber(row.input_tokens),
                    },
                    {
                        header: 'Cached input',
                        numeric: true,
                        cell: (row) => formatNumber(row.cached_input_tokens),
                    },
                    {
                        header: 'Output tokens',
                        numeric: true,
                        cell: (row) => formatNumber(row.output_tokens),
                    },
                ]}
            />
        </WorkspacePage>
    );
}
