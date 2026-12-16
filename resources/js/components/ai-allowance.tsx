import { Link } from '@inertiajs/react';
import { edit as billing } from '@/routes/billing';

/** Null while nothing limits AI requests. */
export type Allowance = {
    plan: 'free' | 'plus';
    limit: number;
    remaining: number;
    resetsAt: string | null;
} | null;

export function AiAllowance({
    allowance,
    unit,
    onNavigate,
}: {
    allowance: Allowance;
    unit:
        | 'AI page generation'
        | 'AI page edit'
        | 'AI text suggestion'
        | 'AI assistant message';
    onNavigate?: () => boolean;
}) {
    if (!allowance) {
        return null;
    }

    const { plan, limit, remaining, resetsAt } = allowance;
    const units = limit === 1 ? unit : `${unit}s`;

    return (
        <p className="text-sm text-muted-foreground">
            {plan === 'plus'
                ? `${remaining} of ${limit} ${units} left this month for this website.`
                : `${remaining} of ${limit} free ${units} left on your account.`}
            {remaining === 0 && resetsAt && (
                <>
                    {' '}
                    The allowance resets on{' '}
                    {new Date(resetsAt).toLocaleDateString(undefined, {
                        dateStyle: 'long',
                        timeZone: 'UTC',
                    })}
                    .
                </>
            )}
            {plan === 'free' && (
                <>
                    {' '}
                    <Link
                        href={billing()}
                        onBefore={onNavigate}
                        className="font-medium underline"
                    >
                        Get more with Plus
                    </Link>
                </>
            )}
        </p>
    );
}
