import { Form, Head, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import InputError from '@/components/input-error';
import PasskeyVerify from '@/components/passkey-verify';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { register } from '@/routes';
import { useUmamiPageView } from '@/hooks/use-umami-page-view';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
    canUsePasskeys: boolean;
    passkeyOrigins: string[];
};

export default function Login({
    status,
    canResetPassword,
    canUsePasskeys,
    passkeyOrigins,
}: Props) {
    const { registrationEnabled, errors: pageErrors } = usePage().props;
    useUmamiPageView('/login');

    return (
        <>
            <Head title="Log in" />
            {status && (
                <p
                    role="status"
                    className="mb-5 rounded-md border border-[#b6d2b8] bg-[#edf6ed] px-3 py-2 text-sm text-[#275638] dark:border-[#355540] dark:bg-[#25382d] dark:text-[#d0e8d5]"
                >
                    {status}
                </p>
            )}

            {canUsePasskeys && (
                <div className="arcane-login-passkeys">
                    <PasskeyVerify origins={passkeyOrigins} />
                </div>
            )}

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="space-y-5"
            >
                {({ processing, errors }) => {
                    // A suspended account is redirected here with an error
                    // that did not come from submitting this form.
                    const emailError = errors.email ?? pageErrors.email;

                    return (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    autoComplete="email"
                                    placeholder="email@example.com"
                                    aria-invalid={Boolean(emailError)}
                                    aria-describedby={
                                        emailError
                                            ? 'login-email-error'
                                            : undefined
                                    }
                                    className="h-11 bg-card text-base sm:text-sm"
                                />
                                <InputError
                                    id="login-email-error"
                                    message={emailError}
                                />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1">
                                    <Label htmlFor="password">Password</Label>
                                    {canResetPassword && (
                                        <TextLink
                                            href={request()}
                                            className="arcane-login-link text-sm"
                                        >
                                            Forgot your password?
                                        </TextLink>
                                    )}
                                </div>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    autoComplete="current-password"
                                    aria-invalid={Boolean(errors.password)}
                                    aria-describedby={
                                        errors.password
                                            ? 'login-password-error'
                                            : undefined
                                    }
                                    className="h-11 bg-card text-base sm:text-sm"
                                />
                                <InputError
                                    id="login-password-error"
                                    message={errors.password}
                                />
                            </div>

                            <div className="flex min-h-6 items-center gap-2.5">
                                <Checkbox id="remember" name="remember" />
                                <Label htmlFor="remember">Remember me</Label>
                            </div>

                            <Button
                                type="submit"
                                className="arcane-login-submit h-11 w-full justify-between px-4"
                                disabled={processing}
                                data-test="login-button"
                            >
                                Log in
                                {processing ? (
                                    <Spinner />
                                ) : (
                                    <ArrowRight aria-hidden="true" />
                                )}
                            </Button>
                        </>
                    );
                }}
            </Form>

            <p className="mt-6 border-t pt-5 text-center text-sm text-muted-foreground">
                {registrationEnabled ? (
                    <>
                        Don’t have an account?{' '}
                        <TextLink
                            href={register()}
                            className="arcane-login-link font-semibold"
                        >
                            Sign up
                        </TextLink>
                    </>
                ) : (
                    'Registration is currently closed.'
                )}
            </p>
        </>
    );
}

Login.layout = {
    title: 'Log in',
    description: 'Open your Arcane Sites workspace.',
};
