import type { Auth } from '@/types/auth';

export type PlanStatusProps = {
    plan: 'free' | 'plus';
    status: string | null;
    endsAt: string | null;
    canUpgrade: boolean;
};

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            registrationEnabled: boolean;
            legalPages: boolean;
            billing: boolean;
            planStatus: PlanStatusProps | null;
            [key: string]: unknown;
        };
    }
}
