import { CircleAlert } from 'lucide-react';

export type Issue = { blockId: string | null; message: string };

/** The checks are advice, so a failed request never stands in the way. */
export async function fetchPageIssues(url: string): Promise<Issue[]> {
    try {
        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
        });

        return response.ok
            ? ((await response.json()) as { issues: Issue[] }).issues
            : [];
    } catch {
        return [];
    }
}

/** Opens the editor with the block selected. */
export function withBlock(editUrl: string, blockId: string) {
    return `${editUrl}?block=${encodeURIComponent(blockId)}`;
}

export function ReadinessList({
    issues,
    editUrl,
    onFix,
}: {
    issues: Issue[];
    editUrl?: string;
    onFix?: (blockId: string) => void;
}) {
    const action =
        'shrink-0 font-medium text-primary underline underline-offset-4';

    return (
        <div className="rounded-lg border bg-muted/40 p-3 text-sm">
            <p className="flex items-center gap-2 font-medium">
                <CircleAlert
                    size={16}
                    className="shrink-0 text-primary"
                    aria-hidden="true"
                />
                {issues.length === 1
                    ? '1 thing to finish'
                    : `${issues.length} things to finish`}
            </p>
            <ul className="mt-2 divide-y">
                {issues.map((issue) => (
                    <li
                        key={`${issue.blockId}:${issue.message}`}
                        className="flex items-start justify-between gap-3 py-2 last:pb-0"
                    >
                        <span className="min-w-0 wrap-anywhere">
                            {issue.message}
                        </span>
                        {issue.blockId !== null && onFix && (
                            <button
                                type="button"
                                className={action}
                                aria-label={`Fix: ${issue.message}`}
                                onClick={() => onFix(issue.blockId!)}
                            >
                                Fix
                            </button>
                        )}
                        {issue.blockId !== null && !onFix && editUrl && (
                            <a
                                className={action}
                                aria-label={`Fix: ${issue.message}`}
                                href={withBlock(editUrl, issue.blockId)}
                            >
                                Fix
                            </a>
                        )}
                    </li>
                ))}
            </ul>
        </div>
    );
}
